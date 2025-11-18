<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CarCategory extends Model
{
    protected $table = 'dacars_car_categories';

    protected $fillable = [
        'name',
        'parent_id',
        'description',
        'status',
        'icon',
        'order',
        'is_featured',
        'is_default',
    ];

    protected $casts = [
        'parent_id'   => 'integer',
        'order'       => 'integer',
        'is_featured' => 'boolean',
        'is_default'  => 'boolean',
    ];

    /* --------------------------
     | Relationships
     * --------------------------*/
    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function translations()
    {
        return $this->hasMany(CarCategoryTranslation::class, 'dacars_car_categories_id');
    }

    public function cars()
    {
        // pivot: dacars_cars_categories (dacars_car_category_id, dacars_car_id)
        return $this->belongsToMany(
            Car::class,
            'dacars_cars_categories',
            'dacars_car_category_id',
            'dacars_car_id'
        );
    }

    /* --------------------------
     | Scopes
     * --------------------------*/
    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published');
    }

    public function scopeFeatured(Builder $q): Builder
    {
        return $q->where('is_featured', true);
    }

    public function scopeDefault(Builder $q): Builder
    {
        return $q->where('is_default', true);
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('order')->orderBy('id');
    }

    /**
     * Join + select traducerea pentru o limbă (fără a pierde coloanele de bază).
     * Adaugă alias-uri: tr_name, tr_description, tr_content
     */
    public function scopeWithLang(Builder $q, ?string $lang = null): Builder
    {
        $lang = $lang ?: app()->getLocale();

        return $q->leftJoin('dacars_car_categories_translations as t', function ($join) use ($lang) {
            $join->on('t.dacars_car_categories_id', '=', 'dacars_car_categories.id')
                ->where('t.lang_code', '=', $lang);
        })
            ->addSelect('dacars_car_categories.*')
            ->addSelect([
                't.name as tr_name',
                't.description as tr_description',
                't.content as tr_content',
            ]);
    }

    /* --------------------------
     | Helpers traduceri (fallback pe valorile de bază)
     * --------------------------*/
    public function translated(?string $lang = null): array
    {
        $lang = $lang ?: app()->getLocale();

        $tr = $this->relationLoaded('translations')
            ? $this->translations->firstWhere('lang_code', $lang)
            : $this->translations()->where('lang_code', $lang)->first();

        return [
            'name'        => $tr->name ?? $this->name,
            'description' => $tr->description ?? $this->description,
            'content'     => $tr->content ?? null,
        ];
    }

    // Atribute derivate utile în API
    public function getNameTranslatedAttribute(): string
    {
        return $this->translated()['name'] ?? '';
    }

    public function getDescriptionTranslatedAttribute(): ?string
    {
        return $this->translated()['description'] ?? null;
    }

    public function getContentTranslatedAttribute(): ?string
    {
        return $this->translated()['content'] ?? null;
    }

    public function prices()
    {
        return $this->hasMany(Price::class, 'category_id');
    }

    public function priceCalendar(): HasOne
    {
        return $this->hasOne(PriceCalendar::class, 'category_id');
    }
}
