<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

use function round_money;
use function round_up;

class Coupon extends Model
{
    protected $table = 'dacars_coupons';

    protected $fillable = [
        'code',
        'type',
        'value',
        'is_unlimited_expires',
        'expires_at',
        'is_unlimited',
        'limit',
        'used',
        'is_date_valid',
        'valid_start_date',
        'valid_end_date',
        'limited_to_email',
    ];

    protected $casts = [
        'value' => 'float',
        'is_unlimited_expires' => 'boolean',
        'is_unlimited' => 'boolean',
        'limit' => 'integer',
        'used' => 'integer',
        'expires_at' => 'datetime',
        'limited_to_email' => 'string',
        'is_date_valid' => 'boolean',
        'valid_start_date' => 'datetime',
        'valid_end_date' => 'datetime',
    ];

    public function scopeActive(Builder $q): Builder
    {
        return $q->where(function ($q) {
            $q->where('is_unlimited_expires', 1)
                ->orWhereNotNull('expires_at')->where('expires_at', '>', Carbon::now());
        })->where(function ($q) {
            $q->where('is_unlimited', 1)
                ->orWhereColumn('used', '<', 'limit');
        });
    }

    public function isValid(): bool
    {
        $timeOk = $this->is_unlimited_expires || (optional($this->expires_at)->isFuture() ?? false);
        $usageOk = $this->is_unlimited || ($this->used < $this->limit);

        return $timeOk && $usageOk;
    }

    public function passesDateWindow(?\DateTimeInterface $bookingStart = null, ?\DateTimeInterface $bookingEnd = null): bool
    {
        if (! $this->is_date_valid) {
            return true;
        }

        if (! $this->valid_start_date && ! $this->valid_end_date) {
            return true;
        }

        $start = $bookingStart ? Carbon::make($bookingStart) : null;
        $end = $bookingEnd ? Carbon::make($bookingEnd) : null;

        if (! $start || ! $end) {
            return false;
        }

        $validStart = $this->valid_start_date ? Carbon::make($this->valid_start_date) : null;
        $validEnd = $this->valid_end_date ? Carbon::make($this->valid_end_date) : null;

        if ($validStart && $start->lt($validStart)) {
            return false;
        }

        if ($validEnd && $end->gt($validEnd)) {
            return false;
        }

        return true;
    }

    public function isValidForPeriod(?\DateTimeInterface $bookingStart = null, ?\DateTimeInterface $bookingEnd = null): bool
    {
        return $this->isValid() && $this->passesDateWindow($bookingStart, $bookingEnd);
    }

    /** @return array{discount: float, newSubtotal: float} */
    public function applyTo(float $subtotal, ?\DateTimeInterface $bookingStart = null, ?\DateTimeInterface $bookingEnd = null): array
    {
        $discount = 0.0;
        if (! $this->isValidForPeriod($bookingStart, $bookingEnd) || $subtotal <= 0) {
            return ['discount' => 0.0, 'newSubtotal' => max(0, $subtotal)];
        }

        $type = strtolower($this->type);
        $subtotal = round_money($subtotal);

        if (in_array($type, ['percent', 'percentage', 'percent_off'])) {
            $discount = round_money($subtotal * ($this->value / 100));
        } else {
            // fixed
            $discount = round_money($this->value);
        }

        $newSubtotal = max(0, round_money($subtotal - $discount));

        return ['discount' => $discount, 'newSubtotal' => $newSubtotal];
    }

    public function calculateDiscount(float $subtotal, ?\DateTimeInterface $bookingStart = null, ?\DateTimeInterface $bookingEnd = null): float
    {
        return $this->applyTo($subtotal, $bookingStart, $bookingEnd)['discount'];
    }
}
