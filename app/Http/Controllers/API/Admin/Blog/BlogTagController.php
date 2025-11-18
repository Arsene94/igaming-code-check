<?php

namespace App\Http\Controllers\API\Admin\Blog;

use App\Http\Controllers\API\BaseCrudController;
use App\Http\Resources\BlogTagResource;
use App\Models\BlogTag;
use App\Models\BlogTagTranslation;

class BlogTagController extends BaseCrudController
{
    protected string $model = BlogTag::class;

    protected array $with = ['translations'];

    protected array $filterable = ['name_like', 'slug'];

    protected ?string $resource = BlogTagResource::class;

    protected array $rulesStore = [
        'name' => 'required|string|max:150',
        'description' => 'nullable|string',
    ];

    protected array $rulesUpdate = [
        'name' => 'sometimes|required|string|max:150',
        'description' => 'nullable|string',
    ];

    protected ?string $translationModel = BlogTagTranslation::class;

    protected array $translationFillable = ['name', 'description'];

    protected string $translationForeignKey = 'blog_tag_id';
}
