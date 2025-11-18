<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    protected $table = 'dacars_bookings';

    protected $fillable = [
        'booking_number',
        'customer_name',
        'customer_email',
        'customer_phone',
        'customer_age',
        'customer_id',
        'traffic_source_id',
        'tracking_campaign_id',
        'tracking_click_id',
        'car_id',
        'car_image',
        'car_name',
        'rental_start_date',
        'rental_end_date',
        'total',
        'sub_total',
        'total_services',
        'advance_payment',
        'price_per_day',
        'with_deposit',
        'deposit_waived',
        'coupon_amount',
        'coupon_code',
        'coupon_type',
        'offers_discount',
        'applied_offers',
        'total_before_wheel_prize',
        'wheel_prize_discount',
        'wheel_of_fortune_prize_id',
        'tax_amount',
        'currency_id',
        'note',
        'status',
        'flight_number',
        'extension_base_end_date',
        'extension_end_date',
        'extension_days',
        'extension_price_per_day',
        'extension_total',
        'extension_paid',
    ];

    protected $casts = [
        'rental_start_date' => 'datetime',
        'rental_end_date' => 'datetime',
        'with_deposit' => 'boolean',
        'deposit_waived' => 'boolean',
        'total' => 'decimal:2',
        'sub_total' => 'decimal:2',
        'total_services' => 'decimal:2',
        'advance_payment' => 'decimal:2',
        'price_per_day' => 'decimal:2',
        'coupon_amount' => 'decimal:2',
        'offers_discount' => 'decimal:2',
        'applied_offers' => 'array',
        'total_before_wheel_prize' => 'decimal:2',
        'wheel_prize_discount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'extension_base_end_date' => 'datetime',
        'extension_end_date' => 'datetime',
        'extension_price_per_day' => 'decimal:2',
        'extension_total' => 'decimal:2',
        'extension_paid' => 'boolean',
        'extension_days' => 'integer',
        'traffic_source_id' => 'integer',
    ];

    // Statusuri uzuale
    public const ST_PENDING = 'pending';

    public const ST_RESERVED = 'reserved';

    public const ST_WAITING_ADVANCE_PAYMENT = 'waiting_advance_payment';

    public const ST_COMPLETED = 'completed';

    public const ST_CANCELLED = 'cancelled';

    public const OVERLAP_STATUSES = [
        self::ST_RESERVED,
    ];

    // region Relationships
    public function customer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function car()
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    public function wheelPrize()
    {
        return $this->belongsTo(WheelOfFortunePrize::class, 'wheel_of_fortune_prize_id');
    }

    public function trafficSource()
    {
        return $this->belongsTo(TrafficSource::class, 'traffic_source_id');
    }
    // endregion

    // region Accessors / Helpers
    public function getDurationDaysAttribute(): int
    {
        if (! $this->rental_start_date || ! $this->rental_end_date) {
            return 0;
        }
        $start = CarbonImmutable::parse($this->rental_start_date)->startOfMinute();
        $end = CarbonImmutable::parse($this->rental_end_date)->startOfMinute();

        $days = $start->diffInDays($end);

        return $days > 0 ? $days : 1; // minim 1 zi
    }

    public function hasDeposit(): bool
    {
        return (bool) $this->with_deposit;
    }
    // endregion

    // region Scopes
    public function scopeForCarBetween(Builder $q, int $carId, $start, $end, $status = self::ST_RESERVED): Builder
    {
        $start = CarbonImmutable::parse($start);
        $end = CarbonImmutable::parse($end);

        return $q->where('car_id', $carId)
            ->where('status', $status)
            ->where(function ($qq) use ($start, $end) {
                $qq->whereBetween('rental_start_date', [$start, $end])
                    ->orWhereBetween('rental_end_date', [$start, $end])
                    ->orWhere(function ($q3) use ($start, $end) {
                        $q3->where('rental_start_date', '<=', $start)
                            ->where('rental_end_date', '>=', $end);
                    });
            });
    }
    // endregion

    public static function generateUniqueBookingNumber(int $startAt = 1000001): string
    {
        $lastNumber = static::query()
            ->whereNotNull('booking_number')
            ->orderByDesc('id')
            ->value('booking_number');

        $prefix = '#';
        $padLength = null;

        if (is_string($lastNumber) && $lastNumber !== '' && preg_match('/^([^\d]*)(\d+)$/', $lastNumber, $matches)) {
            $prefix = $matches[1];
            $padLength = strlen($matches[2]);
            $next = (int) $matches[2] + 1;
        } else {
            $next = $startAt;
        }

        $formatNumber = static function (int $number) use ($prefix, $padLength): string {
            $numeric = $padLength !== null
                ? str_pad((string) $number, $padLength, '0', STR_PAD_LEFT)
                : (string) $number;

            return $prefix.$numeric;
        };

        $candidate = $formatNumber($next);

        while (static::query()->where('booking_number', $candidate)->exists()) {
            $next++;
            $candidate = $formatNumber($next);
        }

        return $candidate;
    }

    protected static function booted(): void
    {
        static::creating(function (Booking $model) {
            if (empty($model->booking_number)) {
                $model->booking_number = static::generateUniqueBookingNumber();
            }
        });
    }

    public function services()
    {
        return $this->belongsToMany(
            Service::class,
            'dacars_booking_service',
            'booking_id',
            'service_id'
        );
    }

    /**
     * Recomandare: recalcul total pe baza sub_total, servicii, coupon, taxe.
     * - $coupon: instance App\Models\Coupon|nullable
     * - $taxes:  Collection<App\Models\Tax>|array
     */
    public function recalcTotals(?Coupon $coupon = null, $taxes = []): self
    {
        $subTotal = (float) $this->sub_total;

        $servicesTotal = (float) ($this->services()->sum('price') ?? 0);
        $this->total_services = round($servicesTotal, 2);

        $couponAmount = 0.0;
        if ($coupon) {
            ['discount' => $couponAmount, 'newSubtotal' => $subTotal] = $coupon->applyTo(
                $subTotal,
                $this->rental_start_date,
                $this->rental_end_date
            );
            $this->coupon_code = $coupon->code;
            $this->coupon_amount = $couponAmount;
        }

        $taxAmount = 0.0;
        foreach (is_array($taxes) ? $taxes : $taxes->all() as $tax) {
            $taxAmount += $tax->amountFor($subTotal + $servicesTotal - $couponAmount);
        }
        $this->tax_amount = round($taxAmount, 2);

        $this->total = round($subTotal + $servicesTotal - $couponAmount + $taxAmount, 2);

        return $this;
    }
}
