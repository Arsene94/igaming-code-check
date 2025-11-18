<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\BlogPostResource;
use App\Models\BlogPost;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class BlogPostController extends BaseCrudController
{
    protected string $model = BlogPost::class;

    protected array $with = [
        'category.translations',
        'tags.translations',
        'author',
        'offers',
        'offers.translations',
        'faqs',
        'faqs.translations',
    ];

    protected array $allowedIncludes = [
        'translations',
        'category',
        'category.translations',
        'tags',
        'tags.translations',
        'offers',
        'offers.translations',
        'faqs',
        'faqs.translations',
        'author',
    ];

    protected array $filterable = [
        'category_id',
        'author_id',
        'slug',
    ];

    protected ?string $resource = BlogPostResource::class;

    protected string $cacheTag = 'blog_posts';

    protected function applyFilters(Builder $query, Request $request): Builder
    {
        $query = parent::applyFilters($query, $request);

        $query->where(function (Builder $builder) {
            $builder
                ->whereNull('published_at')
                ->orWhere('published_at', '<=', now());
        })->where('status', 'published');

        if (! $request->query('sort')) {
            $query->reorder('published_at', 'desc')->orderByDesc('id');
        }

        return $query;
    }
}
