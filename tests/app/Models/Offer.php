<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Offer extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_ARCHIVED = 'archived';

    public const TYPE_PERCENTAGE_DISCOUNT = 'percentage_discount';

    public const TYPE_FIXED_DISCOUNT = 'fixed_discount';

    public const TYPE_FREE_DAY_BONUS = 'free_day_bonus';

    public const TYPE_FREE_SERVICE_UPGRADE = 'free_service_upgrade';

    public const TYPE_DEPOSIT_WAIVER = 'deposit_waiver';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SCHEDULED,
        self::STATUS_PUBLISHED,
        self::STATUS_ARCHIVED,
    ];

    public const OFFER_TYPES = [
        self::TYPE_PERCENTAGE_DISCOUNT,
        self::TYPE_FIXED_DISCOUNT,
        self::TYPE_FREE_DAY_BONUS,
        self::TYPE_FREE_SERVICE_UPGRADE,
        self::TYPE_DEPOSIT_WAIVER,
    ];

    protected $table = 'dacars_offers';

    protected $fillable = [
        'title',
        'slug',
        'description',
        'discount_label',
        'benefits',
        'features',
        'offer_type',
        'offer_value',
        'icon',
        'background_class',
        'text_class',
        'primary_cta_label',
        'primary_cta_url',
        'status',
        'show_on_site',
        'starts_at',
        'ends_at',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'benefits' => 'array',
        'features' => 'array',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'show_on_site' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Offer $offer): void {
            if (auth()->check()) {
                $offer->created_by ??= auth()->id();
                $offer->updated_by ??= auth()->id();
            }
        });

        static::updating(function (Offer $offer): void {
            if (auth()->check()) {
                $offer->updated_by = auth()->id();
            }
        });
    }

    public function scopeActive(Builder $query, ?Carbon $reference = null): Builder
    {
        $reference ??= now();

        return $query
            ->where(function (Builder $builder) use ($reference) {
                $builder
                    ->whereNull('starts_at')
                    ->orWhere('starts_at', '<=', $reference);
            })
            ->where(function (Builder $builder) use ($reference) {
                $builder
                    ->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', $reference);
            });
    }

    public function author()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function translations(): HasMany
    {
        return $this->hasMany(OfferTranslation::class, 'dacars_offers_id');
    }

    public function blogPosts(): BelongsToMany
    {
        return $this->belongsToMany(BlogPost::class, 'blog_post_offer');
    }

    public function scopeWithLang(Builder $query, ?string $lang = null): Builder
    {
        $lang = $lang ?: app()->getLocale();

        return $query
            ->leftJoin('dacars_offers_translations as t', function ($join) use ($lang) {
                $join->on('t.dacars_offers_id', '=', 'dacars_offers.id')
                    ->where('t.lang_code', '=', $lang);
            })
            ->addSelect('dacars_offers.*')
            ->addSelect([
                't.title as tr_title',
                't.description as tr_description',
                't.discount_label as tr_discount_label',
                't.primary_cta_label as tr_primary_cta_label',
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
            'discount_label' => $translation->discount_label ?? $this->discount_label,
            'primary_cta_label' => $translation->primary_cta_label ?? $this->primary_cta_label,
        ];
    }

    public function getTitleTranslatedAttribute(): string
    {
        return (string) ($this->translated()['title'] ?? '');
    }

    public function getDescriptionTranslatedAttribute(): ?string
    {
        return $this->translated()['description'] ?? null;
    }

    public function getDiscountLabelTranslatedAttribute(): ?string
    {
        return $this->translated()['discount_label'] ?? null;
    }

    public function getPrimaryCtaLabelTranslatedAttribute(): ?string
    {
        return $this->translated()['primary_cta_label'] ?? null;
    }
}
