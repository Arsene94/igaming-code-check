<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class FaqCategory extends Model
{
    protected $table = 'dacars_faq_categories';

    protected $fillable = [
        'name',
        'description',
        'order',
        'status',
        'show_on_site',
    ];

    protected $casts = [
        'order' => 'integer',
        'show_on_site' => 'boolean',
    ];

    public function faqs()
    {
        return $this->hasMany(Faq::class, 'category_id');
    }

    public function translations()
    {
        return $this->hasMany(FaqCategoryTranslation::class, 'dacars_faq_categories_id');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published');
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('order')->orderBy('id');
    }

    public function scopeWithLang(Builder $q, ?string $lang = null): Builder
    {
        $lang = $lang ?: app()->getLocale();

        return $q->leftJoin('dacars_faq_categories_translations as t', function ($join) use ($lang): void {
            $join->on('t.dacars_faq_categories_id', '=', 'dacars_faq_categories.id')
                ->where('t.lang_code', '=', $lang);
        })
            ->addSelect('dacars_faq_categories.*')
            ->addSelect([
                't.name as tr_name',
            ]);
    }

    public function translated(?string $lang = null): array
    {
        $lang = $lang ?: app()->getLocale();

        $translation = $this->relationLoaded('translations')
            ? $this->translations->firstWhere('lang_code', $lang)
            : $this->translations()->where('lang_code', $lang)->first();

        return [
            'name' => $translation->name ?? $this->name,
        ];
    }

    public function getNameTranslatedAttribute(): string
    {
        return $this->translated()['name'] ?? '';
    }
}
