<?php

namespace App\Services\Pricing;

use App\Enums\WheelOfFortuneType;
use App\Models\WheelOfFortune;
use App\Models\WheelOfFortunePrize;
use Carbon\CarbonImmutable;

use function round_money;
use function round_up;

class WheelPrizeCalculator
{
    public function resolve(array $payload): array
    {
        $wheelInput = $payload['wheel_prize'] ?? [];

        $prizeId = $payload['wheel_of_fortune_prize_id']
            ?? $payload['wheel_prize_id']
            ?? ($wheelInput['prize_id'] ?? null);

        $wheelId = $payload['wheel_of_fortune_id']
            ?? ($wheelInput['wheel_of_fortune_id'] ?? null);

        $prizeModel = null;
        $wheel = null;

        if ($prizeId) {
            $prizeModel = WheelOfFortunePrize::query()
                ->with('wheelOfFortune.period')
                ->find($prizeId);

            if ($prizeModel && $prizeModel->wheelOfFortune) {
                $wheel = $prizeModel->wheelOfFortune;
                $wheelId = $wheel->id;
            }
        }

        if (! $wheel && $wheelId) {
            $wheel = WheelOfFortune::with('period')->find($wheelId);
        }

        $type = $this->castType($wheel?->type ?? ($wheelInput['type'] ?? null));

        $isEligible = $this->isEligibleForBooking($wheel, $payload);
        if (! $isEligible) {
            $type = null;
        }

        $metadata = [
            'wheel_of_fortune_prize_id' => $prizeModel?->id ?? ($wheelInput['prize_id'] ?? null),
            'wheel_of_fortune_id' => $wheel?->id ?? $wheelId,
            'title' => $wheel?->title ?? ($wheelInput['title'] ?? null),
            'type' => $isEligible ? ($type?->value ?? ($wheelInput['type'] ?? null)) : null,
            'type_label' => $isEligible ? $type?->label() : null,
            'amount' => $wheel?->amount ?? ($wheelInput['amount'] ?? null),
            'description' => $wheel?->description ?? ($wheelInput['description'] ?? null),
            'amount_label' => $wheelInput['amount_label'] ?? null,
            'expires_at' => $wheelInput['expires_at'] ?? null,
            'eligible' => $isEligible,
        ];

        if (! $metadata['type_label'] && isset($metadata['type'])) {
            $metadata['type_label'] = WheelOfFortuneType::tryFrom($metadata['type'])?->label();
        }

        $explicitDiscount = $payload['wheel_prize_discount']
            ?? ($wheelInput['discount_value'] ?? null);

        return [
            'type' => $type,
            'amount' => isset($wheel?->amount)
                ? (float) $wheel->amount
                : (isset($metadata['amount']) ? (float) $metadata['amount'] : null),
            'metadata' => $metadata,
            'prize' => $prizeModel,
            'wheel' => $wheel,
            'explicit_discount' => $explicitDiscount !== null ? (float) $explicitDiscount : null,
        ];
    }

    public function discountForTotal(array $details, float $totalBefore, float $pricePerDay, int $days): float
    {
        $totalBefore = max(0, $totalBefore);

        if ($totalBefore <= 0) {
            return 0.0;
        }

        $discount = $details['explicit_discount'] ?? null;

        $metadata = $details['metadata'] ?? [];

        if (($metadata['eligible'] ?? true) === false) {
            return 0.0;
        }

        if ($discount === null) {
            $discount = $this->computeDiscount(
                $details['type'] ?? null,
                $details['amount'] ?? null,
                $totalBefore,
                $pricePerDay,
                $days
            );
        }

        $discount = round_money(max(0, (float) $discount));

        return round_money(min($discount, $totalBefore));
    }

    protected function computeDiscount(
        ?WheelOfFortuneType $type,
        ?float $amount,
        float $totalBefore,
        float $pricePerDay,
        int $days
    ): float {
        if (! $type) {
            return 0.0;
        }

        $amount = $amount !== null ? max(0, (float) $amount) : 0.0;

        return match ($type) {
            WheelOfFortuneType::PERCENTAGE_DISCOUNT => round_money($totalBefore * ($amount / 100)),
            WheelOfFortuneType::FIXED_DISCOUNT => round_money(min($amount, $totalBefore)),
            WheelOfFortuneType::EXTRA_RENTAL_DAY => round_money(max(0, $pricePerDay) * max(1, (int) round_up($amount ?: 1, 0))),
            default => 0.0,
        };
    }

    protected function castType(WheelOfFortuneType|string|null $type): ?WheelOfFortuneType
    {
        if ($type instanceof WheelOfFortuneType) {
            return $type;
        }

        if (is_string($type)) {
            return WheelOfFortuneType::tryFrom($type);
        }

        return null;
    }

    protected function isEligibleForBooking(?WheelOfFortune $wheel, array $payload): bool
    {
        if (! $wheel) {
            return true;
        }

        $period = $wheel->relationLoaded('period')
            ? $wheel->period
            : $wheel->period()->first();

        if (! $period) {
            return true;
        }

        $months = $period->active_months ?? [];
        if (! is_array($months) || count($months) === 0) {
            return true;
        }

        $startInput = $payload['rental_start_date'] ?? null;
        $endInput = $payload['rental_end_date'] ?? $startInput;

        if (! $startInput) {
            return false;
        }

        try {
            $startDate = CarbonImmutable::parse($startInput);
        } catch (\Throwable) {
            return false;
        }

        try {
            $endDate = $endInput ? CarbonImmutable::parse($endInput) : $startDate;
        } catch (\Throwable) {
            $endDate = $startDate;
        }

        if ($endDate->lessThan($startDate)) {
            [$startDate, $endDate] = [$endDate, $startDate];
        }

        $months = array_values(array_unique(array_map('intval', $months)));

        $cursor = $startDate->startOfMonth();
        $lastMonth = $endDate->startOfMonth();
        $bookingMonths = [];

        while ($cursor->lessThanOrEqualTo($lastMonth)) {
            $bookingMonths[] = $cursor->month;
            $cursor = $cursor->addMonth();
        }

        $bookingMonths = array_unique($bookingMonths);

        return count(array_intersect($months, $bookingMonths)) > 0;
    }
}
