<?php

namespace Tests\Feature;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class BlogCacheInvalidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_blog_cache_is_flushed_when_post_is_saved(): void
    {
        config(['cache.default' => 'array']);
        config(['translation.supported_locales' => ['ro']]);
        Cache::flush();

        $category = BlogCategory::create([
            'name' => 'Noutăți',
        ]);

        $author = \App\Models\User::create([
            'first_name' => 'Alex',
            'last_name' => 'Pop',
            'email' => 'alex@example.com',
            'password' => bcrypt('secret'),
        ]);

        $post = BlogPost::create([
            'category_id' => $category->id,
            'author_id' => $author->id,
            'title' => 'Titlu inițial',
            'excerpt' => 'Rezumat inițial',
            'content' => '<p>Conținut inițial</p>',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ]);

        $this->getJson('/api/blog-posts')
            ->assertOk()
            ->assertJsonFragment([
                'title' => 'Titlu inițial',
            ]);

        $post->update([
            'title' => 'Titlu actualizat',
        ]);

        $this->getJson('/api/blog-posts')
            ->assertOk()
            ->assertJsonFragment([
                'title' => 'Titlu actualizat',
            ]);
    }
}
