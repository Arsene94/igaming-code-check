<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Faq extends Model
{
    protected $table = 'dacars_faqs';

    protected $fillable = [
        'question',
        'answer',
        'category_id',
        'status',
    ];

    protected $casts = [
        'category_id' => 'integer',
    ];

    public function category()
    {
        return $this->belongsTo(FaqCategory::class, 'category_id');
    }

    public function translations()
    {
        return $this->hasMany(FaqTranslation::class, 'dacars_faqs_id');
    }

    public function blogPosts(): BelongsToMany
    {
        return $this->belongsToMany(BlogPost::class, 'blog_post_faq', 'faq_id', 'blog_post_id');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published');
    }

    public function scopeWithLang(Builder $q, ?string $lang = null): Builder
    {
        $lang = $lang ?: app()->getLocale();

        return $q->leftJoin('dacars_faqs_translations as t', function ($join) use ($lang): void {
            $join->on('t.dacars_faqs_id', '=', 'dacars_faqs.id')
                ->where('t.lang_code', '=', $lang);
        })
            ->addSelect('dacars_faqs.*')
            ->addSelect([
                't.question as tr_question',
                't.answer as tr_answer',
            ]);
    }

    public function translated(?string $lang = null): array
    {
        $lang = $lang ?: app()->getLocale();

        $translation = $this->relationLoaded('translations')
            ? $this->translations->firstWhere('lang_code', $lang)
            : $this->translations()->where('lang_code', $lang)->first();

        return [
            'question' => $translation->question ?? $this->question,
            'answer' => $translation->answer ?? $this->answer,
        ];
    }

    public function getQuestionTranslatedAttribute(): string
    {
        return $this->translated()['question'] ?? '';
    }

    public function getAnswerTranslatedAttribute(): string
    {
        return $this->translated()['answer'] ?? '';
    }
}
