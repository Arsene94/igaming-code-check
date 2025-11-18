<?php

namespace App\Observers;

use App\Models\BlogTag;
use App\Support\SlugGenerator;

class BlogTagObserver
{
    public function saving(BlogTag $tag): void
    {
        if (! $tag->name) {
            return;
        }

        if ($tag->isDirty('name') || blank($tag->slug)) {
            $tag->slug = SlugGenerator::generate($tag, $tag->name);
        }
    }
}
