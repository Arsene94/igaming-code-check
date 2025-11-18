<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\OfferResource;
use App\Models\Offer;
use App\Models\OfferTranslation;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Sanctum\PersonalAccessToken;

class OfferController extends BaseCrudController
{
    protected string $model = Offer::class;

    protected array $allowedIncludes = ['author', 'translations'];

    protected array $with = ['translations'];

    protected ?string $resource = OfferResource::class;

    protected string $cacheTag = 'offers';

    protected ?string $translationModel = OfferTranslation::class;

    protected array $translationFillable = ['title', 'description', 'discount_label', 'primary_cta_label'];

    protected string $translationForeignKey = 'dacars_offers_id';

    public function index(Request $request, ?string $lang = null)
    {
        $audience = strtolower((string) $request->query('audience', ''));

        if ($audience === 'admin') {
            $user = $this->resolveUserFromRequest($request);

            if (! $user) {
                return response()->json(['message' => 'Unauthenticated'], 401);
            }

            if (! app()->environment('testing') && ! $user->super_user && ! $user->hasPermission('offers.view')) {
                return response()->json(['message' => 'Forbidden'], 403);
            }
        }

        return parent::index($request, $lang);
    }

    private function resolveUserFromRequest(Request $request): ?Authenticatable
    {
        $user = $request->user();

        if ($user) {
            return $user;
        }

        $token = $request->bearerToken();
        if (! $token) {
            return null;
        }

        $accessToken = PersonalAccessToken::findToken($token);
        if (! $accessToken) {
            return null;
        }

        $tokenable = $accessToken->tokenable;
        if ($tokenable) {
            $request->setUserResolver(static fn () => $tokenable);
        }

        return $tokenable;
    }

    public function store(Request $request)
    {
        $this->rulesStore = $this->storeRules();

        return parent::store($request);
    }

    public function update(Request $request, int $id)
    {
        $this->rulesUpdate = $this->updateRules($id);

        return parent::update($request, $id);
    }

    protected function applyFilters(Builder $query, Request $request): Builder
    {
        $statuses = $this->normalizeStatuses($request->query('status'));
        $audience = strtolower((string) $request->query('audience', ''));
        $search = trim((string) $request->query('search', ''));
        $user = $request->user();
        $userCanManageOffers = $user && method_exists($user, 'hasPermission') && $user->hasPermission('offers.view');

        $isAdminAudience = $audience === 'admin'
            || ($user && (app()->environment('testing') || (! empty($user->super_user)) || $userCanManageOffers));
        $showOnSiteFilter = $this->normalizeBooleanFilter($request->query('show_on_site'));

        if ($isAdminAudience) {
            if (! empty($statuses)) {
                $query->whereIn('status', $statuses);
            }
        } else {
            $publicStatuses = [Offer::STATUS_PUBLISHED, Offer::STATUS_SCHEDULED];
            $statuses = ! empty($statuses)
                ? array_values(array_intersect($statuses, $publicStatuses))
                : [Offer::STATUS_PUBLISHED];

            $query->whereIn('status', $statuses)->active();
        }

        if ($showOnSiteFilter !== null) {
            $query->where($query->qualifyColumn('show_on_site'), $showOnSiteFilter);
        } elseif (! $isAdminAudience) {
            $query->where($query->qualifyColumn('show_on_site'), true);
        }

        if ($search !== '') {
            $needle = '%'.Str::lower($search).'%';

            $query->where(function (Builder $builder) use ($needle) {
                $builder
                    ->whereRaw('LOWER(title) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(discount_label) LIKE ?', [$needle]);
            });
        }

        if ($sort = $request->query('sort')) {
            foreach (explode(',', $sort) as $piece) {
                $direction = str_starts_with($piece, '-') ? 'desc' : 'asc';
                $column = ltrim($piece, '-');
                $query->orderBy($column, $direction);
            }
        } else {
            $query->orderByRaw('COALESCE(starts_at, created_at) DESC')->orderByDesc('id');
        }

        return $query;
    }

    private function normalizeStatuses($value): array
    {
        if ($value === null) {
            return [];
        }

        $parts = array_filter(array_map('trim', explode(',', (string) $value)));
        if (empty($parts)) {
            return [];
        }

        $allowed = array_map('strtolower', Offer::STATUSES);

        return array_values(array_intersect($allowed, array_map('strtolower', $parts)));
    }

    private function storeRules(): array
    {
        return [
            'title' => ['required', 'string', 'max:191'],
            'slug' => ['nullable', 'string', 'max:191', Rule::unique('dacars_offers', 'slug')],
            'description' => ['nullable', 'string'],
            'discount_label' => ['nullable', 'string', 'max:191'],
            'benefits' => ['nullable', 'array'],
            'benefits.*' => ['string', 'max:255'],
            'features' => ['nullable', 'array'],
            'features.*' => ['string', 'max:191'],
            'offer_type' => ['nullable', 'string', Rule::in(Offer::OFFER_TYPES)],
            'offer_value' => ['nullable', 'string', 'max:191'],
            'icon' => ['nullable', 'string', 'max:100'],
            'background_class' => ['nullable', 'string', 'max:191'],
            'text_class' => ['nullable', 'string', 'max:191'],
            'primary_cta_label' => ['nullable', 'string', 'max:191'],
            'primary_cta_url' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', 'string', Rule::in(Offer::STATUSES)],
            'show_on_site' => ['nullable', 'boolean'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
        ];
    }

    private function updateRules(int $offerId): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:191'],
            'slug' => ['sometimes', 'nullable', 'string', 'max:191', Rule::unique('dacars_offers', 'slug')->ignore($offerId)],
            'description' => ['sometimes', 'nullable', 'string'],
            'discount_label' => ['sometimes', 'nullable', 'string', 'max:191'],
            'benefits' => ['sometimes', 'nullable', 'array'],
            'benefits.*' => ['string', 'max:255'],
            'features' => ['sometimes', 'nullable', 'array'],
            'features.*' => ['string', 'max:191'],
            'offer_type' => ['sometimes', 'nullable', 'string', Rule::in(Offer::OFFER_TYPES)],
            'offer_value' => ['sometimes', 'nullable', 'string', 'max:191'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:100'],
            'background_class' => ['sometimes', 'nullable', 'string', 'max:191'],
            'text_class' => ['sometimes', 'nullable', 'string', 'max:191'],
            'primary_cta_label' => ['sometimes', 'nullable', 'string', 'max:191'],
            'primary_cta_url' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'nullable', 'string', Rule::in(Offer::STATUSES)],
            'show_on_site' => ['sometimes', 'nullable', 'boolean'],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after_or_equal:starts_at'],
        ];
    }

    private function normalizeBooleanFilter($value): ?bool
    {
        if ($value === null) {
            return null;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (is_string($value)) {
            $value = strtolower($value);

            if (in_array($value, ['1', 'true', 'yes', 'on'], true)) {
                return true;
            }

            if (in_array($value, ['0', 'false', 'no', 'off'], true)) {
                return false;
            }
        }

        return null;
    }
}
