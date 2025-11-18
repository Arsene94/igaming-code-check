<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Collection;

class Car extends Model
{
    protected $table = 'dacars_cars';

    protected $fillable = [
        'name', 'description', 'content', 'images', 'license_plate', 'make_id', 'status', 'year', 'mileage',
        'vehicle_type_id', 'transmission_id', 'fuel_type_id', 'number_of_seats', 'number_of_doors', 'vin',
        'deposit', 'acquisition_cost', 'weight', 'weight_front', 'is_partner', 'partner_id', 'partner_percentage',
        'itp_expires_at', 'rovinieta_expires_at', 'insurance_expires_at',
    ];

    protected $casts = [
        'year' => 'integer',
        'mileage' => 'integer',
        'number_of_seats' => 'integer',
        'number_of_doors' => 'integer',
        'deposit' => 'integer',
        'acquisition_cost' => 'float',
        'weight' => 'integer',
        'weight_front' => 'integer',
        'is_partner' => 'boolean',
        'partner_percentage' => 'integer',
        'itp_expires_at' => 'date',
        'rovinieta_expires_at' => 'date',
        'insurance_expires_at' => 'date',
        'images' => 'array',
    ];

    /* Relationships */
    public function make()
    {
        return $this->belongsTo(CarMake::class, 'make_id');
    }

    public function type()
    {
        return $this->belongsTo(CarType::class, 'vehicle_type_id');
    }

    public function transmission()
    {
        return $this->belongsTo(CarTransmission::class, 'transmission_id');
    }

    public function fuel()
    {
        return $this->belongsTo(CarFuel::class, 'fuel_type_id');
    }

    public function partner()
    {
        return $this->belongsTo(User::class, 'partner_id');
    }

    public function translations()
    {
        return $this->hasMany(CarTranslation::class, 'dacars_cars_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(
            CarCategory::class,
            'dacars_cars_categories',     // pivot table
            'dacars_car_id',              // this model FK on pivot
            'dacars_car_category_id'      // related model FK on pivot
        );
    }

    // (opțional) o categorie „principală”
    public function primaryCategory(): ?CarCategory
    {
        if (! $this->relationLoaded('categories')) {
            $this->load('categories');
        }

        // alege după is_default sau order; fallback: prima
        return $this->categories
            ->sortByDesc('is_default')
            ->sortBy('order')
            ->first();
    }

    public function colors()
    {
        return $this->belongsToMany(
            CarColor::class,
            'dacars_cars_colors',
            'dacars_car_id',
            'dacars_car_color_id'
        )->withTimestamps();
    }

    public function reviews()
    {
        return $this->hasMany(CarReview::class, 'car_id');
    }

    public function views()
    {
        return $this->hasMany(CarView::class, 'car_id');
    }

    public function expenses()
    {
        return $this->hasMany(Expense::class, 'car_id');
    }

    public function cashflows(): HasMany
    {
        return $this->hasMany(CarCashflow::class, 'car_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class, 'car_id');
    }

    public function serviceReports()
    {
        return $this->hasMany(ServiceReport::class, 'car_id');
    }

    /* Scopes */
    public function scopeAvailable(Builder $q): Builder
    {
        return $q->where('status', 'available');
    }

    public function scopeWithLang(Builder $q, ?string $lang = null): Builder
    {
        $lang = $lang ?: app()->getLocale();

        return $q->leftJoin('dacars_cars_translations as t', function ($join) use ($lang) {
            $join->on('t.dacars_cars_id', '=', 'dacars_cars.id')
                ->where('t.lang_code', '=', $lang);
        })
            ->addSelect('dacars_cars.*')
            ->addSelect([
                't.name as tr_name',
                't.description as tr_description',
                't.content as tr_content',
            ]);
    }

    /* Helpers traduceri */
    public function translated(?string $lang = null): array
    {
        $lang = $lang ?: app()->getLocale();
        $tr = $this->relationLoaded('translations')
            ? $this->translations->firstWhere('lang_code', $lang)
            : $this->translations()->where('lang_code', $lang)->first();

        return [
            'name' => $tr->name ?? $this->name,
            'description' => $tr->description ?? $this->description,
            'content' => $tr->content ?? $this->content,
        ];
    }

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

    /* Extras */
    public function averageRating(): float
    {
        if ($this->relationLoaded('reviews')) {
            $avg = (float) $this->reviews->avg('star');
        } else {
            $avg = (float) $this->reviews()->avg('star');
        }

        return round($avg, 2);
    }

    /**
     * Normalizează câmpul `images` la o listă de URL-uri/paths.
     */
    public function imagesList(): array
    {
        return $this->normalizeImagesPayload($this->getAttributeValue('images'));
    }

    /**
     * Prima imagine: `$car->image_first`
     */
    public function getImageFirstAttribute(): ?string
    {
        $list = $this->imagesList();

        return $list[0] ?? null;
    }

    /**
     * Alias mai prietenos: `$car->image_preview`
     */
    public function getImagePreviewAttribute(): ?string
    {
        return $this->image_first;
    }

    /**
     * Să poți folosi în Resource ca array sigur: `$car->images_array`
     */
    public function getImagesArrayAttribute(): array
    {
        return $this->imagesList();
    }

    public function setImagesAttribute($value): void
    {
        $normalized = $this->normalizeImagesPayload($value);

        if ($normalized === []) {
            $this->attributes['images'] = null;

            return;
        }

        $this->attributes['images'] = $this->castAttributeAsJson('images', $normalized);
    }

    protected function normalizeImagesPayload(mixed $value): array
    {
        if ($value instanceof Collection) {
            $value = $value->all();
        } elseif ($value instanceof Arrayable) {
            $value = $value->toArray();
        }

        if ($value === null) {
            return [];
        }

        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                return [];
            }

            $decoded = json_decode($value, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $value = $decoded;
            } else {
                $value = preg_split('/[\s,;]+/u', $value, -1, PREG_SPLIT_NO_EMPTY);
            }
        }

        if (is_object($value) && ! $value instanceof Collection) {
            $value = (array) $value;
        }

        if (! is_array($value)) {
            $value = [$value];
        }

        $normalized = [];

        foreach ($value as $item) {
            if ($item instanceof Collection) {
                $item = $item->all();
            } elseif ($item instanceof Arrayable) {
                $item = $item->toArray();
            }

            if (is_string($item)) {
                $item = trim($item);
            } elseif (is_array($item)) {
                $item = $item['url']
                    ?? $item['img']
                    ?? $item['path']
                    ?? $item['src']
                    ?? $item['value']
                    ?? null;
                $item = is_string($item) ? trim($item) : '';
            } elseif (is_object($item)) {
                $item = $item->url
                    ?? $item->img
                    ?? $item->path
                    ?? $item->src
                    ?? (string) $item;
                $item = is_string($item) ? trim($item) : '';
            } else {
                $item = '';
            }

            if ($item !== '') {
                $normalized[] = $item;
            }
        }

        return array_values(array_unique($normalized));
    }

    /**
     * Prețul de bază al mașinii din categoria „principală”.
     * Folosește relațiile încărcate dacă există, altfel face o interogare minimă.
     */
    public function basePrice(): ?float
    {
        // dacă avem deja încărcate categories.prices, citim din memorie
        if ($this->relationLoaded('categories')) {
            $cat = $this->primaryCategory();
            if (! $cat) {
                return null;
            }

            // dacă prețele sunt încărcate
            if ($cat->relationLoaded('prices') && $cat->prices->isNotEmpty()) {
                // ia ultimul (sau după regulile tale)
                $price = optional($cat->prices->last())->price;

                return $price !== null ? (float) $price : null;
            }
        }

        // fallback minim: selectează categoria și ultimul preț din DB
        $cat = $this->categories()
            ->orderByDesc('is_default')
            ->orderBy('order')
            ->first();

        if (! $cat) {
            return null;
        }

        $price = $cat->prices()->latest('id')->value('price');

        return $price !== null ? (float) $price : null;
    }


    /**
     * Atașează la query coloanele virtuale: min_price, max_price (agregate din prices)
     */
    public function scopeWithPriceStats(Builder $q): Builder
    {
        $sub = DB::table('dacars_cars_categories as cc')
            ->join('prices as p', 'p.category_id', '=', 'cc.dacars_car_category_id')
            ->selectRaw('cc.dacars_car_id as car_id, MIN(p.price) as min_price, MAX(p.price) as max_price')
            ->groupBy('cc.dacars_car_id');

        return $q->leftJoinSub($sub, 'price_stats', function ($join) {
            $join->on('price_stats.car_id', '=', 'dacars_cars.id');
        })
            ->addSelect('dacars_cars.*')
            ->addSelect('price_stats.min_price', 'price_stats.max_price');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'car_id');
    }
}
