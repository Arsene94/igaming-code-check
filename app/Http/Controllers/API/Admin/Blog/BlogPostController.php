<?php

namespace App\Http\Controllers\API\Admin\Blog;

use App\Http\Controllers\API\BaseCrudController;
use App\Http\Resources\BlogPostResource;
use App\Models\BlogPost;
use App\Models\BlogPostTranslation;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class BlogPostController extends BaseCrudController
{
    protected string $model = BlogPost::class;

    protected array $with = ['category', 'tags', 'author', 'translations', 'offers', 'offers.translations', 'faqs', 'faqs.translations'];

    protected array $filterable = ['title_like', 'status', 'category_id', 'author_id', 'slug'];

    protected ?string $resource = BlogPostResource::class;

    protected ?string $translationModel = BlogPostTranslation::class;

    protected string $cacheTag = 'blog_posts';

    protected array $translationFillable = [
        'title',
        'excerpt',
        'content',
        'meta_title',
        'meta_description',
        'og_title',
        'og_description',
        'twitter_title',
        'twitter_description',
    ];

    protected string $translationForeignKey = 'blog_post_id';

    private const META_FIELDS = [
        'meta_title',
        'meta_description',
        'og_type',
        'og_title',
        'og_description',
        'og_image',
        'og_url',
        'twitter_card',
        'twitter_title',
        'twitter_description',
        'twitter_image',
    ];

    protected array $rulesStore = [
        'category_id' => 'required|exists:blog_categories,id',
        'author_id' => 'required|exists:users,id',
        'title' => 'required|string|max:200',
        'excerpt' => 'nullable|string',
        'image' => 'nullable',
        'content' => 'required|string',
        'status' => 'nullable|string|in:draft,published',
        'published_at' => 'nullable|date',
        'meta_title' => 'nullable|string|max:200',
        'meta_description' => 'nullable|string|max:500',
        'og_type' => 'nullable|string|max:100',
        'og_title' => 'nullable|string|max:200',
        'og_description' => 'nullable|string|max:500',
        'og_image' => 'nullable|string|max:2048',
        'og_url' => 'nullable|string|max:2048',
        'twitter_card' => 'nullable|string|max:100',
        'twitter_title' => 'nullable|string|max:200',
        'twitter_description' => 'nullable|string|max:500',
        'twitter_image' => 'nullable|string|max:2048',
        'tag_ids' => 'sometimes|array',
        'tag_ids.*' => 'integer|exists:blog_tags,id',
        'offer_ids' => 'sometimes|array',
        'offer_ids.*' => 'integer|exists:dacars_offers,id',
        'faq_ids' => 'sometimes|array',
        'faq_ids.*' => 'integer|exists:dacars_faqs,id',
    ];

    protected array $rulesUpdate = [
        'category_id' => 'sometimes|required|exists:blog_categories,id',
        'author_id' => 'sometimes|required|exists:users,id',
        'title' => 'sometimes|required|string|max:200',
        'excerpt' => 'nullable|string',
        'image' => 'sometimes|nullable',
        'content' => 'sometimes|required|string',
        'status' => 'sometimes|required|string|in:draft,published',
        'published_at' => 'nullable|date',
        'meta_title' => 'nullable|string|max:200',
        'meta_description' => 'nullable|string|max:500',
        'og_type' => 'nullable|string|max:100',
        'og_title' => 'nullable|string|max:200',
        'og_description' => 'nullable|string|max:500',
        'og_image' => 'nullable|string|max:2048',
        'og_url' => 'nullable|string|max:2048',
        'twitter_card' => 'nullable|string|max:100',
        'twitter_title' => 'nullable|string|max:200',
        'twitter_description' => 'nullable|string|max:500',
        'twitter_image' => 'nullable|string|max:2048',
        'tag_ids' => 'sometimes|array',
        'tag_ids.*' => 'integer|exists:blog_tags,id',
        'offer_ids' => 'sometimes|array',
        'offer_ids.*' => 'integer|exists:dacars_offers,id',
        'faq_ids' => 'sometimes|array',
        'faq_ids.*' => 'integer|exists:dacars_faqs,id',
    ];

    public function store(Request $request)
    {
        $validated = $this->validatorFor($request, true)->validate();

        $payload = Arr::except($validated, ['tag_ids', 'offer_ids', 'faq_ids', 'image']);
        $tagIds = $validated['tag_ids'] ?? null;
        $offerIds = $validated['offer_ids'] ?? null;
        $faqIds = $validated['faq_ids'] ?? null;
        $explicitOgUrl = $validated['og_url'] ?? null;

        if ($request->hasFile('image')) {
            $payload['image'] = $this->storeImage($request->file('image'));
        } elseif (array_key_exists('image', $validated)) {
            $payload['image'] = $this->normalizeImageValue($validated['image']);
        }

        $payload = $this->applyMetaDefaults($payload, null, true);
        $payload = $this->normalizeMetaFields($payload);

        $post = new BlogPost($payload);
        $post->save();

        $this->ensureOgUrl($post, $explicitOgUrl, true, null);

        if ($tagIds !== null) {
            $post->tags()->sync($tagIds);
        }

        if ($offerIds !== null) {
            $post->offers()->sync($offerIds);
        }

        if ($faqIds !== null) {
            $post->faqs()->sync($faqIds);
        }

        $post->load($this->with);

        $this->cacheFlush();

        return $this->resource
            ? $this->resource::make($post)->response()->setStatusCode(201)
            : response()->json($post, 201);
    }

    public function update(Request $request, int $id)
    {
        $post = BlogPost::findOrFail($id);

        $validated = $this->validatorFor($request, false)->validate();

        $payload = Arr::except($validated, ['tag_ids', 'offer_ids', 'faq_ids', 'image']);
        $tagIds = $validated['tag_ids'] ?? null;
        $offerIds = $validated['offer_ids'] ?? null;
        $faqIds = $validated['faq_ids'] ?? null;
        $explicitOgUrl = $validated['og_url'] ?? null;

        $previousTitle = $post->title;
        $previousExcerpt = $post->excerpt;
        $previousImage = $post->image;
        $previousSlug = $post->slug;

        if ($request->hasFile('image')) {
            $this->deleteStoredImage($post->image);
            $payload['image'] = $this->storeImage($request->file('image'));
        } elseif (array_key_exists('image', $validated)) {
            $normalized = $this->normalizeImageValue($validated['image']);

            if ($normalized === null && $post->image) {
                $this->deleteStoredImage($post->image);
            }

            $payload['image'] = $normalized;
        }

        $payload = $this->applyMetaDefaults(
            $payload,
            $post,
            false,
            [
                'title' => $previousTitle,
                'excerpt' => $previousExcerpt,
                'image' => $previousImage,
            ]
        );
        $payload = $this->normalizeMetaFields($payload);

        $post->fill($payload);
        $post->save();

        $this->ensureOgUrl($post, $explicitOgUrl, false, $previousSlug);

        if ($request->has('tag_ids')) {
            $post->tags()->sync($tagIds ?? []);
        }

        if ($request->has('offer_ids')) {
            $post->offers()->sync($offerIds ?? []);
        }

        if ($request->has('faq_ids')) {
            $post->faqs()->sync($faqIds ?? []);
        }

        $post->load($this->with);

        $this->cacheFlush();

        return $this->resource
            ? $this->resource::make($post)
            : response()->json($post);
    }

    private function validatorFor(Request $request, bool $isStore)
    {
        $this->hydrateMultipartPutPayload($request);

        $rules = $isStore ? $this->rulesStore : $this->rulesUpdate;

        $input = $request->all();

        foreach (['tag_ids', 'offer_ids', 'faq_ids'] as $key) {
            if (isset($input[$key]) && is_string($input[$key])) {
                $request->merge([
                    $key => $this->extractRelationIds($input[$key]) ?? [],
                ]);
            }
        }

        foreach ([
            'tags' => 'tag_ids',
            'offers' => 'offer_ids',
            'faqs' => 'faq_ids',
        ] as $source => $target) {
            if ($request->has($source) && ! $request->has($target)) {
                $ids = $this->extractRelationIds($request->input($source));

                if ($ids !== null) {
                    $request->merge([$target => $ids]);
                }
            }
        }

        $validator = Validator::make($request->all(), $rules);

        $validator->sometimes('image', 'image|max:5120', fn () => $request->hasFile('image'));

        return $validator;
    }

    private function hydrateMultipartPutPayload(Request $request): void
    {
        if (! $request->isMethod('put') && ! $request->isMethod('patch')) {
            return;
        }

        if ($request->request->count() > 0 || $request->files->count() > 0) {
            return;
        }

        $contentType = $request->headers->get('Content-Type');

        if (! is_string($contentType) || stripos($contentType, 'multipart/form-data') === false) {
            return;
        }

        [$fields, $files] = $this->parseMultipartPayload($request);

        if ($fields) {
            $request->request->add($fields);
        }

        if ($files) {
            $request->files->add($files);
        }
    }

    private function parseMultipartPayload(Request $request): array
    {
        $contentType = $request->headers->get('Content-Type', '');

        if (! preg_match('/boundary=(.*)$/', $contentType, $matches)) {
            return [[], []];
        }

        $boundary = trim($matches[1], '"');

        if ($boundary === '') {
            return [[], []];
        }

        $raw = $request->getContent();

        if ($raw === '') {
            return [[], []];
        }

        $parts = preg_split('/-+'.preg_quote($boundary, '/').'/', $raw);

        $fields = [];
        $files = [];

        foreach ($parts as $part) {
            $part = ltrim($part, "\r\n");

            if ($part === '' || $part === '--') {
                continue;
            }

            [$rawHeaders, $value] = array_pad(explode("\r\n\r\n", $part, 2), 2, null);

            if ($rawHeaders === null || $value === null) {
                continue;
            }

            $value = $this->trimMultipartEnding($value);

            $headers = explode("\r\n", trim($rawHeaders));
            $name = null;
            $filename = null;
            $mimeType = null;

            foreach ($headers as $headerLine) {
                $headerLine = trim($headerLine);

                if (stripos($headerLine, 'Content-Disposition:') === 0) {
                    if (preg_match('/name="([^"]*)"/', $headerLine, $nameMatch)) {
                        $name = $nameMatch[1];
                    }

                    if (preg_match('/filename="([^"]*)"/', $headerLine, $fileMatch)) {
                        $filename = $fileMatch[1];
                    }
                }

                if (stripos($headerLine, 'Content-Type:') === 0) {
                    $mimeType = trim(substr($headerLine, strlen('Content-Type:')));
                }
            }

            if (! $name) {
                continue;
            }

            if ($filename !== null && $filename !== '') {
                $tempPath = tempnam(sys_get_temp_dir(), 'laravel-put');

                if ($tempPath === false) {
                    continue;
                }

                file_put_contents($tempPath, $value);

                $uploaded = new UploadedFile(
                    $tempPath,
                    $filename,
                    $mimeType ?: null,
                    \UPLOAD_ERR_OK,
                    true
                );

                $this->assignMultipartValue($files, $name, $uploaded);

                continue;
            }

            $this->assignMultipartValue($fields, $name, $value);
        }

        return [$fields, $files];
    }

    private function normalizeMetaFields(array $payload): array
    {
        foreach (self::META_FIELDS as $field) {
            if (array_key_exists($field, $payload)) {
                $payload[$field] = $this->normalizeNullableString($payload[$field]);
            }
        }

        return $payload;
    }

    private function applyMetaDefaults(array $payload, ?BlogPost $post = null, bool $isStore = false, array $previous = []): array
    {
        $title = $payload['title'] ?? $post?->title;
        $excerpt = array_key_exists('excerpt', $payload)
            ? $payload['excerpt']
            : ($post?->excerpt);
        $image = array_key_exists('image', $payload)
            ? $payload['image']
            : ($post?->image);

        $previousTitle = $previous['title'] ?? $post?->title;
        $previousExcerpt = $previous['excerpt'] ?? $post?->excerpt;
        $previousImage = $previous['image'] ?? $post?->image;

        $payload = $this->fillMetaField($payload, 'meta_title', $title, $post?->meta_title, $previousTitle, $isStore);
        $payload = $this->fillMetaField($payload, 'og_title', $title, $post?->og_title, $previousTitle, $isStore);
        $payload = $this->fillMetaField($payload, 'twitter_title', $title, $post?->twitter_title, $previousTitle, $isStore);

        $payload = $this->fillMetaField($payload, 'meta_description', $excerpt, $post?->meta_description, $previousExcerpt, $isStore);
        $payload = $this->fillMetaField($payload, 'og_description', $excerpt, $post?->og_description, $previousExcerpt, $isStore);
        $payload = $this->fillMetaField($payload, 'twitter_description', $excerpt, $post?->twitter_description, $previousExcerpt, $isStore);

        $payload = $this->fillMetaField($payload, 'og_image', $image, $post?->og_image, $previousImage, $isStore);
        $payload = $this->fillMetaField($payload, 'twitter_image', $image, $post?->twitter_image, $previousImage, $isStore);

        return $payload;
    }

    private function fillMetaField(array $payload, string $field, ?string $baseValue, ?string $currentValue, ?string $previousBase, bool $isStore): array
    {
        if ($baseValue === null) {
            return $payload;
        }

        if (array_key_exists($field, $payload)) {
            if (blank($payload[$field])) {
                $payload[$field] = $baseValue;
            }

            return $payload;
        }

        if ($isStore) {
            $payload[$field] = $baseValue;

            return $payload;
        }

        if ($currentValue === null || $currentValue === $previousBase) {
            $payload[$field] = $baseValue;
        }

        return $payload;
    }

    private function ensureOgUrl(BlogPost $post, ?string $requestedOgUrl, bool $isStore, ?string $previousSlug): void
    {
        if (! blank($requestedOgUrl)) {
            return;
        }

        $generated = $this->generateBlogUrl($post);

        if ($isStore) {
            if ($post->og_url !== $generated) {
                $post->og_url = $generated;
                $post->save();
            }

            return;
        }

        $previousUrl = $previousSlug ? $this->generateBlogUrlFromSlug($previousSlug) : null;

        if ($post->og_url === null || $post->og_url === $previousUrl) {
            if ($post->og_url !== $generated) {
                $post->og_url = $generated;
                $post->save();
            }
        }
    }

    private function generateBlogUrl(BlogPost $post): string
    {
        $slug = $post->slug ?: Str::slug((string) $post->title);

        return $this->generateBlogUrlFromSlug($slug);
    }

    private function generateBlogUrlFromSlug(string $slug): string
    {
        return url('/blog/'.ltrim($slug, '/'));
    }

    private function normalizeNullableString($value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $trimmed = trim($value);

            if ($trimmed === '' || Str::lower($trimmed) === 'null') {
                return null;
            }

            return $trimmed;
        }

        return null;
    }

    private function trimMultipartEnding(string $value): string
    {
        if (str_ends_with($value, "\r\n")) {
            return substr($value, 0, -2);
        }

        return $value;
    }

    private function assignMultipartValue(array &$target, string $key, $value): void
    {
        if (strpos($key, '[') === false) {
            if (isset($target[$key])) {
                $existing = $target[$key];
                $target[$key] = is_array($existing) ? array_merge($existing, [$value]) : [$existing, $value];
            } else {
                $target[$key] = $value;
            }

            return;
        }

        $base = strstr($key, '[', true);

        if ($base === false) {
            $target[$key] = $value;

            return;
        }

        preg_match_all('/\[([^\]]*)\]/', $key, $matches);

        $segments = array_merge([$base], $matches[1]);
        $lastIndex = count($segments) - 1;
        $current = &$target;

        foreach ($segments as $index => $segment) {
            $isLast = $index === $lastIndex;

            if ($segment === '') {
                if ($isLast) {
                    $current[] = $value;

                    return;
                }

                $current[] = [];
                end($current);
                $current = &$current[key($current)];

                continue;
            }

            if ($isLast) {
                if (isset($current[$segment])) {
                    $existing = $current[$segment];

                    if (is_array($existing)) {
                        $existing[] = $value;
                        $current[$segment] = $existing;
                    } else {
                        $current[$segment] = [$existing, $value];
                    }
                } else {
                    $current[$segment] = $value;
                }

                return;
            }

            if (! isset($current[$segment]) || ! is_array($current[$segment])) {
                $current[$segment] = [];
            }

            $current = &$current[$segment];
        }
    }

    private function explodeDelimitedValues(string $value): array
    {
        $segments = array_map('trim', explode(',', $value));

        return array_values(array_filter($segments, fn ($segment) => $segment !== ''));
    }

    private function extractRelationIds($value): ?array
    {
        if ($value === null) {
            return null;
        }

        if (is_string($value)) {
            $value = $this->explodeDelimitedValues($value);
        }

        if (! is_array($value)) {
            return null;
        }

        $ids = [];

        foreach ($value as $item) {
            if (is_int($item)) {
                $ids[] = $item;
                continue;
            }

            if (is_string($item) && ctype_digit($item)) {
                $ids[] = (int) $item;
                continue;
            }

            if (is_array($item) && isset($item['id']) && ctype_digit((string) $item['id'])) {
                $ids[] = (int) $item['id'];
                continue;
            }

            if (is_object($item) && isset($item->id) && ctype_digit((string) $item->id)) {
                $ids[] = (int) $item->id;
            }
        }

        $ids = array_values(array_unique(array_filter($ids, fn ($id) => $id > 0)));

        return array_map(static fn ($id) => (int) $id, $ids);
    }

    private function storeImage(UploadedFile $file): string
    {
        return $file->store('blog', 'public');
    }

    private function normalizeImageValue($value): ?string
    {
        return $this->normalizeNullableString($value);
    }

    private function deleteStoredImage(?string $path): void
    {
        if (! $path) {
            return;
        }

        $disk = Storage::disk('public');

        $normalized = $path;

        if (Str::startsWith($normalized, ['http://', 'https://'])) {
            $normalized = parse_url($normalized, PHP_URL_PATH) ?: $normalized;
        }

        if (Str::startsWith($normalized, '/')) {
            $normalized = ltrim($normalized, '/');
        }

        if (Str::startsWith($normalized, 'storage/')) {
            $normalized = Str::after($normalized, 'storage/');
        }

        if ($normalized !== '' && $disk->exists($normalized)) {
            $disk->delete($normalized);
        }
    }
}
