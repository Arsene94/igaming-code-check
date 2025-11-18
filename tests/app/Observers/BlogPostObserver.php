<?php

namespace App\Observers;

use App\Models\BlogPost;
use App\Support\Cache\CacheTagInvalidator;
use App\Support\SlugGenerator;

class BlogPostObserver
{
    public function __construct(private readonly CacheTagInvalidator $cacheInvalidator)
    {
    }

    public function saving(BlogPost $post): void
    {
        if (! $post->title) {
            return;
        }

        if ($post->isDirty('title') || blank($post->slug)) {
            $post->slug = SlugGenerator::generate($post, $post->title);
        }
    }

    public function saved(BlogPost $post): void
    {
        $this->flushPublicCache();
    }

    public function deleted(BlogPost $post): void
    {
        $this->flushPublicCache();
    }

    public function forceDeleted(BlogPost $post): void
    {
        $this->flushPublicCache();
    }

    private function flushPublicCache(): void
    {
        $this->cacheInvalidator->flush(['blog_posts']);
    }
}
