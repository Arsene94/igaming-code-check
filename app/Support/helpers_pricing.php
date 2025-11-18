<?php

use App\Models\Booking;
use App\Models\Car;
use App\Models\DynamicPrice;
use Carbon\Carbon;

if (! function_exists('round_up')) {
    function round_up(float $value, int $precision = 2): float
    {
        $multiplier = 10 ** max(0, $precision);

        return $multiplier === 0
            ? $value
            : ceil(($value * $multiplier) - 1e-9) / $multiplier;
    }
}

if (! function_exists('round_money')) {
    function round_money(float $value): float
    {
        return round_up($value, 0);
    }
}

if (! function_exists('dynamicPriceDates')) {
    /**
     * Găsește perioada de DynamicPrice care se suprapune cu intervalul dat
     * (sau cu ziua curentă dacă nu ai date) și calculează nr. de zile suprapuse.
     *
     * returnează ['dynamicPrice' => DynamicPrice|null, 'days' => int]
     */
    function dynamicPriceDates(?string $startDate = null, ?string $endDate = null): array
    {
        if ($startDate && $endDate) {
            $start = Carbon::parse($startDate)->startOfDay();
            $end = Carbon::parse($endDate)->endOfDay();

            if ($start->gt($end)) {
                return ['dynamicPrice' => null, 'days' => 0];
            }

            $dp = DynamicPrice::query()
                ->where('enabled', 1)
                ->where(function ($q) use ($start, $end) {
                    $q->whereDate('start_from', '<=', $end->toDateString())
                        ->whereDate('end_to', '>=', $start->toDateString());
                })
                ->with(['percentages' => fn ($q) => $q->orderBy('percentage_start')])
                ->orderBy('start_from', 'desc')
                ->first();

            $days = 0;
            if ($dp && $dp->percentages->isNotEmpty()) {
                $overlapStart = $start->max(Carbon::parse($dp->start_from)->startOfDay());
                $overlapEnd = $end->min(Carbon::parse($dp->end_to)->endOfDay());
                if ($overlapStart->lte($overlapEnd)) {
                    $days = $overlapStart->diffInDays($overlapEnd) + 1; // inclusiv
                }
            }

            return ['dynamicPrice' => $dp ?: null, 'days' => (int) $days];
        }

        // fără interval -> azi
        $today = Carbon::now()->startOfDay();
        $dp = DynamicPrice::query()
            ->where('enabled', 1)
            ->whereDate('start_from', '<=', $today->toDateString())
            ->whereDate('end_to', '>=', $today->toDateString())
            ->with(['percentages' => fn ($q) => $q->orderBy('percentage_start')])
            ->orderBy('start_from', 'desc')
            ->first();

        return [
            'dynamicPrice' => $dp && $dp->percentages->isNotEmpty() ? $dp : null,
            'days' => 1,
        ];
    }
}

if (! function_exists('occupancyRate')) {
    /**
     * Rată de ocupare (în %) pe interval, după modelul tău, dar adaptată la schema nouă (dacars_bookings).
     */
    function occupancyRate(?string $startDate, ?string $endDate): float
    {
        if (! $startDate || ! $endDate) {
            return 0;
        }
        $start = Carbon::parse($startDate, 'Europe/Bucharest')->startOfDay();
        $end = Carbon::parse($endDate, 'Europe/Bucharest')->endOfDay();
        if ($start->gt($end)) {
            return 0;
        }

        $totalCars = Car::count();
        if ($totalCars === 0) {
            return 0;
        }

        $reservations = Booking::query()
            ->where('status', 'reserved')
            ->where(function ($q) use ($start, $end) {
                $q->where('rental_start_date', '<=', $end)
                    ->where('rental_end_date', '>=', $start);
            })
            ->get(['car_id', 'rental_start_date', 'rental_end_date']);

        $longTermCarIds = [];

        foreach ($reservations as $r) {
            if (! $r->rental_start_date || ! $r->rental_end_date || ! $r->car_id) {
                continue;
            }

            $reservationStart = Carbon::parse($r->rental_start_date, 'Europe/Bucharest');
            $reservationEnd = Carbon::parse($r->rental_end_date, 'Europe/Bucharest');

            if ($reservationStart->lte($reservationEnd) && ($reservationStart->diffInDays($reservationEnd) + 1) >= 21) {
                $longTermCarIds[$r->car_id] = true;
            }
        }

        $effectiveCarCount = $totalCars - count($longTermCarIds);
        if ($effectiveCarCount <= 0) {
            return 0;
        }

        $totalOccupiedDays = 0;
        foreach ($reservations as $r) {
            if (! $r->rental_start_date || ! $r->rental_end_date) {
                continue;
            }

            if ($r->car_id && isset($longTermCarIds[$r->car_id])) {
                continue;
            }

            $reservationStart = Carbon::parse($r->rental_start_date, 'Europe/Bucharest');
            $reservationEnd = Carbon::parse($r->rental_end_date, 'Europe/Bucharest');

            $effectiveStart = $reservationStart->greaterThan($start) ? $reservationStart : $start;
            $effectiveEnd = $reservationEnd->lessThan($end) ? $reservationEnd : $end;

            if ($effectiveStart->lte($effectiveEnd)) {
                $totalOccupiedDays += $effectiveStart->diffInDays($effectiveEnd) + 1;
            }
        }

        $totalDays = $start->diffInDays($end) + 1;
        if ($totalDays <= 0) {
            return 0;
        }

        return round_up(($totalOccupiedDays / ($totalDays * $effectiveCarCount)) * 100, 2);
    }
}
