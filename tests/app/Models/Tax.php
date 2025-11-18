<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class Tax extends Model
{
    protected $table = 'dacars_taxes';

    protected $fillable = ['name', 'percentage', 'status', 'priority'];

    protected $casts = [
        'percentage' => 'float',
        'priority'   => 'integer',
    ];

    public function translations()
    {
        return $this->hasMany(TaxTranslation::class, 'dacars_taxes_id');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published');
    }

    public function scopeOrdered(Builder $q): Builder
    {
        return $q->orderBy('priority')->orderBy('id');
    }

    public function scopeWithLang(Builder $q, ?string $lang = null): Builder
    {
        $lang = $lang ?: app()->getLocale();

        return $q->leftJoin('dacars_taxes_translations as t', function ($join) use ($lang) {
            $join->on('t.dacars_taxes_id', '=', 'dacars_taxes.id')
                ->where('t.lang_code', '=', $lang);
        })
            ->addSelect('dacars_taxes.*')
            ->addSelect(['t.name as tr_name']);
    }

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

    /** Returnează suma de taxă pentru un subtotal. */
    public function amountFor(float $subtotal): float
    {
        $rate = max(0, (float) $this->percentage);
        return round($subtotal * $rate / 100, 2);
    }
}
