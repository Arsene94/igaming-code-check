<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BlogPost extends Model
{
    protected $fillable = [
        'category_id',
        'author_id',
        'title',
        'excerpt',
        'image',
        'content',
        'status',
        'published_at',
        'meta_title',
        'meta_description',
        'og_type',
        'og_title',
        'og_description',
        'og_image',
        'og_url',
        'twitter_card',
        'twitter_title',
        'twitter_description',
        'twitter_image',
    ];

    protected $casts = [
        'published_at' => 'datetime',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(BlogTag::class, 'blog_post_tag');
    }

    public function offers(): BelongsToMany
    {
        return $this->belongsToMany(Offer::class, 'blog_post_offer');
    }

    public function faqs(): BelongsToMany
    {
        return $this->belongsToMany(Faq::class, 'blog_post_faq');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(BlogPostTranslation::class, 'blog_post_id');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('status', 'published')
            ->where(function (Builder $builder) {
                $builder
                    ->whereNull('published_at')
                    ->orWhere('published_at', '<=', now());
            });
    }

    public function scopeWithLang(Builder $query, ?string $lang = null): Builder
    {
        $lang = $lang ?: app()->getLocale();

        return $query
            ->leftJoin('blog_post_translations as t', function ($join) use ($lang): void {
                $join->on('t.blog_post_id', '=', 'blog_posts.id')
                    ->where('t.lang_code', '=', $lang);
            })
            ->addSelect('blog_posts.*')
            ->addSelect([
                't.title as tr_title',
                't.excerpt as tr_excerpt',
                't.content as tr_content',
                't.meta_title as tr_meta_title',
                't.meta_description as tr_meta_description',
                't.og_title as tr_og_title',
                't.og_description as tr_og_description',
                't.twitter_title as tr_twitter_title',
                't.twitter_description as tr_twitter_description',
            ]);
    }

    public function translated(?string $lang = null): array
    {
        $lang = $lang ?: app()->getLocale();

        $translation = $this->relationLoaded('translations')
            ? $this->translations->firstWhere('lang_code', $lang)
            : $this->translations()->where('lang_code', $lang)->first();

        return [
            'title' => $translation->title ?? $this->title,
            'excerpt' => $translation->excerpt ?? $this->excerpt,
            'content' => $translation->content ?? $this->content,
            'meta_title' => $translation->meta_title ?? $this->meta_title,
            'meta_description' => $translation->meta_description ?? $this->meta_description,
            'og_title' => $translation->og_title ?? $this->og_title,
            'og_description' => $translation->og_description ?? $this->og_description,
            'twitter_title' => $translation->twitter_title ?? $this->twitter_title,
            'twitter_description' => $translation->twitter_description ?? $this->twitter_description,
        ];
    }
}
