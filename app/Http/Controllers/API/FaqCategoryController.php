<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\FaqCategoryResource;
use App\Models\FaqCategory;
use App\Models\FaqCategoryTranslation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class FaqCategoryController extends BaseCrudController
{
    protected string $model = FaqCategory::class;

    protected array $with = ['translations'];

    protected array $filterable = ['status', 'order', 'name_like'];

    protected array $allowedIncludes = ['faqs', 'faqs.translations'];

    protected ?string $resource = FaqCategoryResource::class;

    protected string $cacheTag = 'faq_categories';

    protected array $rulesStore = [
        'name' => 'required|string|max:120',
        'description' => 'nullable|string|max:400',
        'order' => 'nullable|integer|min:0|max:255',
        'status' => 'nullable|string|in:published,pending,unavailable',
        'show_on_site' => 'nullable|boolean',
    ];

    protected array $rulesUpdate = [
        'name' => 'sometimes|required|string|max:120',
        'description' => 'sometimes|nullable|string|max:400',
        'order' => 'sometimes|nullable|integer|min:0|max:255',
        'status' => 'sometimes|nullable|string|in:published,pending,unavailable',
        'show_on_site' => 'sometimes|nullable|boolean',
    ];

    protected ?string $translationModel = FaqCategoryTranslation::class;

    protected array $translationFillable = ['name'];

    protected string $translationForeignKey = 'dacars_faq_categories_id';

    protected function applyFilters(Builder $query, Request $request): Builder
    {
        $builder = parent::applyFilters($query, $request);

        $showOnSite = $this->normalizeBooleanFilter($request->query('show_on_site'));

        if ($showOnSite !== null) {
            $builder->where($builder->qualifyColumn('show_on_site'), $showOnSite);
        } elseif ($this->shouldLimitToVisible($request)) {
            $builder->where($builder->qualifyColumn('show_on_site'), true);
        }

        return $builder;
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

    private function shouldLimitToVisible(Request $request): bool
    {
        $audience = strtolower((string) $request->query('audience', ''));

        if ($audience === 'admin') {
            return false;
        }

        $user = $request->user();
        $canBypass = false;

        if ($user) {
            $hasPermission = method_exists($user, 'hasPermission') && $user->hasPermission('faq_categories.view');
            $canBypass = app()->environment('testing') || (! empty($user->super_user)) || $hasPermission;
        }

        if ($canBypass) {
            return false;
        }

        return true;
    }
}
