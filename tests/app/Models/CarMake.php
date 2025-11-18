<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class CarMake extends Model
{
    protected $table = 'dacars_car_makes';

    protected $fillable = ['name', 'logo', 'status'];

    /* Relationships */
    public function translations()
    {
        return $this->hasMany(CarMakeTranslation::class, 'dacars_car_makes_id');
    }

    public function cars()
    {
        return $this->hasMany(Car::class, 'make_id');
    }

    /* Scopes */
    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published');
    }

    public function scopeWithLang(Builder $q, ?string $lang = null): Builder
    {
        $lang = $lang ?: app()->getLocale();

        return $q->leftJoin('dacars_car_makes_translations as t', function ($join) use ($lang) {
            $join->on('t.dacars_car_makes_id', '=', 'dacars_car_makes.id')
                ->where('t.lang_code', '=', $lang);
        })
            ->addSelect('dacars_car_makes.*')
            ->addSelect(['t.name as tr_name']);
    }

    /* Helpers traduceri */
    public function translated(?string $lang = null): array
    {
        $lang = $lang ?: app()->getLocale();

        $tr = $this->relationLoaded('translations')
            ? $this->translations->firstWhere('lang_code', $lang)
            : $this->translations()->where('lang_code', $lang)->first();

        return ['name' => $tr->name ?? $this->name];
    }

    public function getNameTranslatedAttribute(): string
    {
        return $this->translated()['name'] ?? '';
    }
}
