<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\CategoryResource;
use App\Models\CarCategory;
use App\Models\CarCategoryTranslation;

class CarCategoryController extends BaseCrudController
{
    protected string $model = CarCategory::class;
    protected array $with = ['translations'];
    protected array $filterable = ['status','name_like','parent_id'];
    protected ?string $resource = CategoryResource::class;

    protected string $cacheTag = 'carcategories';

    protected array $rulesStore = [
        'name'         => 'required|string|max:120',
        'parent_id'    => 'nullable|integer|min:0',
        'description'  => 'nullable|string|max:400',
        'status'       => 'nullable|string|in:published,pending,unavailable',
        'icon'         => 'nullable|string|max:60',
        'order'        => 'nullable|integer|min:0|max:255',
        'is_featured'  => 'nullable|integer|in:0,1',
        'is_default'   => 'nullable|integer|in:0,1',
    ];

    protected ?string $translationModel   = CarCategoryTranslation::class;
    protected array   $translationFillable = ['name','description','content'];
    protected string  $translationForeignKey = 'dacars_car_categories_id';
}
