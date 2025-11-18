<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class CarFuel extends Model
{
    protected $table = 'dacars_car_fuels';
    protected $fillable = ['name','icon','status'];

    public function translations()
    {
        return $this->hasMany(CarFuelTranslation::class, 'dacars_car_fuels_id');
    }

    public function cars()
    {
        return $this->hasMany(Car::class, 'fuel_type_id');
    }

    public function scopePending(Builder $q) { return $q->where('status','pending'); }

    public function scopeWithLang(Builder $q, ?string $lang = null): Builder
    {
        $lang = $lang ?: app()->getLocale();
        return $q->leftJoin('dacars_car_fuels_translations as t', function ($join) use ($lang) {
            $join->on('t.dacars_car_fuels_id', '=', 'dacars_car_fuels.id')
                ->where('t.lang_code', '=', $lang);
        })
            ->addSelect('dacars_car_fuels.*', 't.name as tr_name');
    }

    public function translated(?string $lang = null): array
    {
        $lang = $lang ?: app()->getLocale();
        $tr = $this->relationLoaded('translations')
            ? $this->translations->firstWhere('lang_code',$lang)
            : $this->translations()->where('lang_code',$lang)->first();

        return ['name' => $tr->name ?? $this->name];
    }

    public function getNameTranslatedAttribute(): string
    {
        return $this->translated()['name'] ?? '';
    }
}
