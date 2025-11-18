<?php

namespace App\Http\Controllers\API;

use App\Services\Translation\TranslatableEntityDefinition;
use App\Services\Translation\TranslatableEntityRegistry;
use App\Support\Crud\Traits\HandlesCaching;
use App\Support\Crud\Traits\HandlesFiltering;
use App\Support\Crud\Traits\HandlesIncludes;
use App\Support\Crud\Traits\HandlesTranslations;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Routing\Controller;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;

abstract class BaseCrudController extends Controller
{
    use HandlesCaching, HandlesFiltering, HandlesIncludes, HandlesTranslations;

    private ?string $resolvedLanguage = null;

    private array $translationVisited = [];

    private ?TranslatableEntityRegistry $translationRegistry = null;

    /** @var class-string<Model> */
    protected string $model;

    /** Eager-load implicit (fallback dacă nu se folosește ?include=) */
    protected array $with = [];

    /** Validări simple (alternative la FormRequest) – pot rămâne goale dacă folosești FormRequest */
    protected array $rulesStore = [];

    protected array $rulesUpdate = [];

    /** @var class-string<JsonResource>|null */
    protected ?string $resource = null;

    protected int $hardMaxLimit = 100;

    protected function resource(): ?string
    {
        return $this->resource;
    }

    protected function baseQuery(Request $r): Builder
    {
        $q = ($this->model)::query();
        $includes = $this->parseIncludes($r);
        $q->when($includes, fn ($b) => $b->with($includes),
            fn ($b) => $this->with ? $b->with($this->with) : $b);

        return $this->applyLanguageScope($q, $r);
    }

    /* ---------------- GET ---------------- */

    public function index(Request $r, ?string $lang = null)
    {
        $language = $this->resolveLanguage($r);

        // ---- non-paginated LIMIT path ----
        if ($limit = (int) $r->query('limit', 0)) {
            $limit = max(1, min($limit, $this->hardMaxLimit));

            $parts = $r->query();
            ksort($parts);
            $tags = $this->cacheTags();
            $key = $this->cacheKey('index:limit', [$parts, $limit, $language], $tags);
            $ttl = now()->addMinutes(10);

            $items = $this->cacheRemember($key, $ttl, function () use ($r, $limit) {
                $q = $this->applyFilters($this->baseQuery($r), $r);
                $items = $q->limit($limit)->get();

                return $this->applyLanguageToResult($items, $r);
            }, $tags);

            return $this->resource
                ? ($this->resource)::collection($items)
                : response()->json($items);
        }

        // ---- existing paginated path ----
        $perPage = (int) $r->query('per_page', 20);
        $parts = $r->query();
        ksort($parts);
        $tags = $this->cacheTags();
        $key = $this->cacheKey('index', [$parts, $language], $tags);
        $ttl = now()->addMinutes(10);

        $page = $this->cacheRemember($key, $ttl, function () use ($r, $perPage) {
            $q = $this->applyFilters($this->baseQuery($r), $r);
            $page = $q->paginate($perPage)->appends($r->query());

            return $this->applyLanguageToResult($page, $r);
        }, $tags);

        return $this->resource
            ? ($this->resource)::collection($page)
            : response()->json($page);
    }

    protected function cacheTags(): array
    {
        // allow controllers to set: protected string $cacheTag = 'cars';
        $tag = property_exists($this, 'cacheTag') && $this->cacheTag
            ? $this->cacheTag
            : class_basename($this->model);

        return [strtolower($tag)];
    }

    public function show(Request $r, int $id, ?string $lang = null)
    {
        $includes = $this->parseIncludes($r);
        $parts = $r->query();
        ksort($parts);
        $language = $this->resolveLanguage($r);

        $tags = $this->cacheTags();
        $key = $this->cacheKey('show', [$id, $parts, $includes, $language], $tags);
        $ttl = now()->addMinutes(10);

        $item = $this->cacheRemember($key, $ttl, function () use ($r, $id) {
            $item = $this->baseQuery($r)->findOrFail($id);

            return $this->applyLanguageToResult($item, $r);
        }, $tags);

        return $this->resource ? $this->resource::make($item) : response()->json($item);
    }

    protected function resolveLanguage(Request $r): string
    {
        if ($this->resolvedLanguage !== null) {
            return $this->resolvedLanguage;
        }

        $lang = $r->route('lang');

        if (! is_string($lang) || $lang === '') {
            $lang = config('dacars.translation_source_language', 'ro');
        }

        $this->resolvedLanguage = strtolower($lang);

        app()->setLocale($this->resolvedLanguage);

        return $this->resolvedLanguage;
    }

    protected function applyLanguageScope(Builder $q, Request $r): Builder
    {
        $definition = $this->translatableDefinition();

        if (! $definition || ! method_exists($this->model, 'scopeWithLang')) {
            return $q;
        }

        $language = $this->resolveLanguage($r);

        return $q->withLang($language);
    }

    protected function applyLanguageToResult(mixed $result, Request $request): mixed
    {
        $definition = $this->translatableDefinition();

        if (! $definition) {
            return $result;
        }

        return $this->mapTranslationsOnResult($result, $definition);
    }

    protected function translatableDefinition(): ?TranslatableEntityDefinition
    {
        return app(TranslatableEntityRegistry::class)->find($this->model);
    }

    private function mapTranslationsOnResult(mixed $result, TranslatableEntityDefinition $definition): mixed
    {
        $this->translationVisited = [];

        if ($result instanceof Model) {
            return $this->mapTranslationOnModel($result, $definition);
        }

        if ($result instanceof Collection) {
            return $result->map(fn ($item) => $item instanceof Model
                ? $this->mapTranslationOnModel($item, $definition)
                : $item);
        }

        if ($result instanceof LengthAwarePaginator) {
            $result->setCollection(
                $result->getCollection()->map(fn ($item) => $item instanceof Model
                    ? $this->mapTranslationOnModel($item, $definition)
                    : $item)
            );

            return $result;
        }

        return $result;
    }

    private function mapTranslationOnModel(?Model $model, TranslatableEntityDefinition $definition): ?Model
    {
        if (! $model) {
            return $model;
        }

        $objectId = spl_object_id($model);

        if (isset($this->translationVisited[$objectId])) {
            return $model;
        }

        $this->translationVisited[$objectId] = true;

        foreach ($definition->fields as $field) {
            $alias = 'tr_'.$field;
            $translated = $model->getAttribute($alias);

            if ($translated !== null) {
                $model->setAttribute($field, $translated);
            }

            $model->makeHidden([$alias]);
        }

        if (method_exists($model, 'translated')) {
            $language = $this->resolvedLanguage ?? config('dacars.translation_source_language', 'ro');
            $translated = (array) $model->translated($language);

            foreach ($definition->fields as $field) {
                if ($model->getAttribute('tr_'.$field) !== null) {
                    continue;
                }

                if (array_key_exists($field, $translated) && $translated[$field] !== null) {
                    $model->setAttribute($field, $translated[$field]);
                }
            }
        }

        foreach ($model->getRelations() as $relation) {
            $this->mapTranslationOnRelation($relation);
        }

        return $model;
    }

    private function mapTranslationOnRelation(mixed $relation): void
    {
        if ($relation instanceof Model) {
            $this->mapNestedModel($relation);

            return;
        }

        if ($relation instanceof Collection) {
            $relation->transform(function ($item) {
                if (! $item instanceof Model) {
                    return $item;
                }

                $this->mapNestedModel($item);

                return $item;
            });
        }
    }

    private function mapNestedModel(Model $model): void
    {
        $definition = $this->translationRegistry()->find($model::class);

        if ($definition) {
            $this->mapTranslationOnModel($model, $definition);

            return;
        }

        foreach ($model->getRelations() as $relation) {
            $this->mapTranslationOnRelation($relation);
        }
    }

    private function translationRegistry(): TranslatableEntityRegistry
    {
        return $this->translationRegistry ??= app(TranslatableEntityRegistry::class);
    }

    /* ---------------- WRITE ---------------- */

    public function store(Request $r)
    {
        if ($this->rulesStore) {
            Validator::make($r->all(), $this->rulesStore)->validate();
        }
        //        $this->authorize('create', $this->model);

        $item = new $this->model;
        $item->fill($r->all());
        $item->save();

        $this->cacheFlush();

        return $this->resource
            ? $this->resource::make($item)->response()->setStatusCode(201)
            : response()->json($item, 201);
    }

    public function update(Request $r, int $id)
    {
        if ($this->rulesUpdate) {
            Validator::make($r->all(), $this->rulesUpdate)->validate();
        }

        $item = ($this->model)::findOrFail($id);
        //        $this->authorize('update', $item);

        $item->fill($r->all());
        $item->save();

        $this->cacheFlush();

        return $this->resource ? $this->resource::make($item) : response()->json($item);
    }

    public function destroy(int $id)
    {
        $item = ($this->model)::findOrFail($id);
        //        $this->authorize('delete', $item);

        $item->delete();
        $this->cacheFlush();

        return response()->json(['deleted' => true]);
    }
}
