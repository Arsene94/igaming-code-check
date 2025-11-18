<?php

namespace App\Models;

use App\Enums\WheelOfFortuneType;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @mixin \Illuminate\Database\Eloquent\Builder */
class WheelOfFortune extends Model
{
    protected $table = 'dacars_wheel_of_fortunes';

    protected $fillable = [
        'period_id',
        'title',
        'description',
        'color',
        'probability',
        'type',
        'amount',
    ];

    protected $casts = [
        'period_id' => 'integer',
        'probability' => 'float',
        'type' => WheelOfFortuneType::class,
        'amount' => 'float',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(WheelOfFortunePeriod::class, 'period_id');
    }

    public function prizes(): HasMany
    {
        return $this->hasMany(WheelOfFortunePrize::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(WheelOfFortuneTranslation::class, 'dacars_wheel_of_fortunes_id');
    }

    public function scopeWithLang(Builder $q, ?string $lang = null): Builder
    {
        $lang = $lang ?: app()->getLocale();

        return $q->leftJoin('dacars_wheel_of_fortunes_translations as t', function ($join) use ($lang) {
            $join->on('t.dacars_wheel_of_fortunes_id', '=', 'dacars_wheel_of_fortunes.id')
                ->where('t.lang_code', '=', $lang);
        })
            ->addSelect('dacars_wheel_of_fortunes.*')
            ->addSelect([
                't.title as tr_title',
                't.description as tr_description',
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
            'description' => $translation->description ?? $this->description,
        ];
    }
}
