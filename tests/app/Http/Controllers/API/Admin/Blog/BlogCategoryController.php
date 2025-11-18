<?php

namespace App\Http\Controllers\API\Admin\Blog;

use App\Http\Controllers\API\BaseCrudController;
use App\Http\Resources\BlogCategoryResource;
use App\Models\BlogCategory;
use App\Models\BlogCategoryTranslation;

class BlogCategoryController extends BaseCrudController
{
    protected string $model = BlogCategory::class;

    protected array $with = ['translations'];

    protected array $filterable = ['name_like', 'slug'];

    protected ?string $resource = BlogCategoryResource::class;

    protected array $rulesStore = [
        'name' => 'required|string|max:150',
        'description' => 'nullable|string',
    ];

    protected array $rulesUpdate = [
        'name' => 'sometimes|required|string|max:150',
        'description' => 'nullable|string',
    ];

    protected ?string $translationModel = BlogCategoryTranslation::class;

    protected array $translationFillable = ['name', 'description'];

    protected string $translationForeignKey = 'blog_category_id';
}
