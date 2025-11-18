<?php

namespace App\Observers;

use App\Models\BlogCategory;
use App\Support\SlugGenerator;

class BlogCategoryObserver
{
    public function saving(BlogCategory $category): void
    {
        if (! $category->name) {
            return;
        }

        if ($category->isDirty('name') || blank($category->slug)) {
            $category->slug = SlugGenerator::generate($category, $category->name);
        }
    }
}
