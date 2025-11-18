<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;

class Service extends Model
{
    protected $table = 'dacars_services';

    protected $fillable = [
        'name','description','content','price','image','logo','status',
    ];

    protected $casts = [
        'price' => 'float',
    ];

    public function translations()
    {
        return $this->hasMany(ServiceTranslation::class, 'dacars_services_id');
    }

    public function bookings()
    {
        return $this->belongsToMany(
            Booking::class,
            'dacars_booking_service',
            'service_id',
            'booking_id'
        );
    }

    public function scopePending(Builder $q) { return $q->where('status','pending'); }

    public function scopeWithLang(Builder $q, ?string $lang = null): Builder
    {
        $lang = $lang ?: app()->getLocale();

        return $q->leftJoin('dacars_services_translations as t', function ($join) use ($lang) {
            $join->on('t.dacars_services_id', '=', 'dacars_services.id')
                ->where('t.lang_code', '=', $lang);
        })
            ->addSelect('dacars_services.*', 't.name as tr_name', 't.description as tr_description', 't.content as tr_content');
    }

    public function translated(?string $lang = null): array
    {
        $lang = $lang ?: app()->getLocale();
        $tr = $this->relationLoaded('translations')
            ? $this->translations->firstWhere('lang_code',$lang)
            : $this->translations()->where('lang_code',$lang)->first();

        return [
            'name'        => $tr->name ?? $this->name,
            'description' => $tr->description ?? $this->description,
            'content'     => $tr->content ?? $this->content,
        ];
    }

    public function getNameTranslatedAttribute(): string        { return $this->translated()['name'] ?? ''; }
    public function getDescriptionTranslatedAttribute(): ?string{ return $this->translated()['description'] ?? null; }
    public function getContentTranslatedAttribute(): ?string    { return $this->translated()['content'] ?? null; }
}
