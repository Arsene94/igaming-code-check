<?php

namespace App\Services\Pricing;

use App\Models\Car;
use App\Models\CarCategory;
use App\Models\DynamicPrice;
use App\Models\Price;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class CarPriceService
{
    public function rentalDays(?string $start, ?string $end): int
    {
        if (! $start || ! $end) {
            return 1;
        }

        $startDate = \Carbon\Carbon::parse($start);
        $endDate = \Carbon\Carbon::parse($end);

        // Calculează diferența în zile (pozitivă)
        $days = ceil($startDate->floatDiffInDays($endDate));

        return max($days, 1);
    }

    public function pickPriceForDays(Collection $prices, int $days): ?Price
    {
        if ($prices->isEmpty()) {
            return null;
        }

        $candidates = $prices->filter(function ($p) use ($days) {
            $min = (int) ($p->days ?? 0);
            $max = $p->days_end !== null ? (int) $p->days_end : PHP_INT_MAX;

            return $days >= $min && $days <= $max;
        });

        if ($candidates->isEmpty()) {
            return $prices->filter(fn ($p) => (int) ($p->days ?? 0) <= $days)
                ->sortByDesc('days')
                ->first() ?: $prices->sortBy('days')->first();
        }

        return $candidates->sortBy([['days', 'desc'], ['days_end', 'asc']])->first();
    }

    /** helper: cel mai mic preț din lista de Price */
    protected function minPrice(Collection $prices): float
    {
        if ($prices->isEmpty()) {
            return 0.0;
        }

        return (float) $prices->pluck('price')->filter()->min() ?: 0.0;
    }

    protected function dynamicPercent(?string $start, ?string $end): float
    {
        // folosește helperul tău: dacă datele lipsesc, el ia „azi”
        if (function_exists('dynamicPriceDates')) {
            $dp = dynamicPriceDates($start, $end)['dynamicPrice'] ?? null;
            if (! $dp) {
                return 0.0;
            }

            $percentages = $dp->relationLoaded('percentages')
                ? $dp->percentages
                : $dp->percentages()->orderBy('percentage_start')->get();

            if ($percentages->isEmpty()) {
                return 0.0;
            }

            $occupancy = null;
            if (function_exists('occupancyRate')) {
                if ($start && $end) {
                    $occupancy = occupancyRate($start, $end);
                } else {
                    $today = Carbon::now('Europe/Bucharest')->toDateString();
                    $occupancy = occupancyRate($today, $today);
                }
            }

            $match = $occupancy === null
                ? $percentages->first()
                : $this->matchPercentageForOccupancy($percentages, $occupancy);

            $value = $match->percentage_amount ?? 0;

            return is_numeric($value) ? (float) $value : 0.0;
        }

        // fallback simplu dacă nu ai helperul
        $pct = 0.0;
        if ($start && $end) {
            $dp = DynamicPrice::where('enabled', 1)
                ->whereDate('start_from', '<=', Carbon::parse($end))
                ->whereDate('end_to', '>=', Carbon::parse($start))
                ->first();
        } else {
            $today = Carbon::today('Europe/Bucharest');
            $dp = DynamicPrice::where('enabled', 1)
                ->whereDate('start_from', '<=', $today)
                ->whereDate('end_to', '>=', $today)
                ->first();
        }
        if ($dp) {
            $percentages = $dp->percentages()->orderBy('percentage_start')->get();
            if ($percentages->isNotEmpty()) {
                $occupancy = null;
                if (function_exists('occupancyRate')) {
                    if ($start && $end) {
                        $occupancy = occupancyRate($start, $end);
                    } else {
                        $today = Carbon::now('Europe/Bucharest')->toDateString();
                        $occupancy = occupancyRate($today, $today);
                    }
                }

                $match = $occupancy === null
                    ? $percentages->first()
                    : $this->matchPercentageForOccupancy($percentages, $occupancy);

                $value = $match->percentage_amount ?? 0;
                $pct = is_numeric($value) ? (float) $value : 0.0;
            }
        }

        return $pct;
    }

    private function matchPercentageForOccupancy(Collection $percentages, float $occupancy): mixed
    {
        $match = $percentages->first(function ($percentage) use ($occupancy) {
            $min = (float) ($percentage->percentage_start ?? 0);
            $max = $percentage->percentage_end !== null ? (float) $percentage->percentage_end : null;

            return $occupancy >= $min && ($max === null || $occupancy <= $max);
        });

        if ($match) {
            return $match;
        }

        $fallback = $percentages
            ->filter(function ($percentage) use ($occupancy) {
                return ($percentage->percentage_start ?? 0) <= $occupancy;
            })
            ->sortByDesc('percentage_start')
            ->first();

        if ($fallback) {
            return $fallback;
        }

        return $percentages->sortBy('percentage_start')->first() ?? $percentages->first();
    }

    /**
     * Dacă există interval (start & end):
     *  - alege tier-ul de preț după nr. de zile
     *  - trimite și totalurile
     *
     * Dacă NU există interval:
     *  - alege CEL MAI MIC preț / zi
     *  - aplică DynamicPrice curent
     *  - NU calculează totaluri (days=0)
     */
    public function applyRatesToCars(iterable $cars, ?string $start, ?string $end, float $cascoPercent = 20.0): void
    {
        $hasRange = $start && $end;
        $days = $hasRange ? $this->rentalDays($start, $end) : 1; // intern
        $dynPct = $this->dynamicPercent($start, $end);

        foreach ($cars as $car) {
            /** @var Car $car */
            $category = method_exists($car, 'primaryCategory')
                ? $car->primaryCategory()
                : ($car->relationLoaded('categories')
                    ? $car->categories->first()
                    : $car->categories()->first());

            $basePerDay = 0.0;
            $calendarPct = 0.0;
            $calendarFlat = 0.0;

            if ($category) {
                $prices = $category->relationLoaded('prices')
                    ? $category->prices
                    : $category->prices()->get();

                if ($hasRange) {
                    // după nr. de zile
                    $priceRow = $this->pickPriceForDays($prices, $days);
                    $basePerDay = (float) ($priceRow->price ?? 0);
                } else {
                    // FĂRĂ interval: ia cel mai mic preț
                    $basePerDay = $this->minPrice($prices);
                }

                $calendarRaw = $this->calendarRawValue($category, $start, $end);
                $structured = $this->interpretCalendarStructuredValue($calendarRaw, $days, $basePerDay);

                if ($structured['base'] !== null) {
                    $basePerDay = $structured['base'];
                }

                $calendarPct = $structured['percent'] ?? ($calendarRaw !== null ? $this->parseCalendarValue($calendarRaw) : 0.0);
                $calendarFlat = $structured['flat'];
            }

            // aplică dinamic + casco pe valori brute
            $dynamicAdj = $dynPct ? $basePerDay * $dynPct / 100.0 : 0.0;
            $calendarAdj = $calendarPct ? $basePerDay * $calendarPct / 100.0 : 0.0;
            $rateNoCasco = $basePerDay + $dynamicAdj + $calendarAdj + $calendarFlat;

            $roundedBase = $this->roundAmount($basePerDay);
            $roundedRate = $this->roundAmount($rateNoCasco);

            $roundedRateCasco = $this->roundAmount(
                $roundedRate * (1 + ($cascoPercent / 100.0))
            );

            // decorate core
            $car->rental_rate = $roundedRate;
            $car->rental_rate_casco = $roundedRateCasco;
            $car->base_price_per_day = $roundedBase;

            if ($hasRange) {
                // trimitem și totalurile doar când avem date
                $car->days = $days;                  // pentru Resource
                $car->total_without_deposit = $this->roundAmount($days * $roundedRateCasco);
                $car->total_deposit = $this->roundAmount($days * $roundedRate);
            } else {
                // fără interval -> days=0 (Resource nu va afișa totalurile)
                $car->days = 0;
                // NU setăm total_* ca să nu apară în frontend
                unset($car->total_without_deposit, $car->total_deposit);
            }
        }
    }

    private function roundAmount(float $value): int
    {
        return (int) round($value, 0, PHP_ROUND_HALF_UP);
    }

    private function calendarRawValue(CarCategory $category, ?string $start, ?string $end): ?string
    {
        $calendar = $category->relationLoaded('priceCalendar')
            ? $category->priceCalendar
            : $category->priceCalendar()->first();

        if (! $calendar) {
            return null;
        }

        $targetDate = $this->resolveCalendarDate($start, $end);
        $column = $this->monthColumn($targetDate->month);

        if (! $column) {
            return null;
        }

        $raw = $calendar->{$column} ?? null;

        return $raw === null ? null : (string) $raw;
    }

    private function resolveCalendarDate(?string $start, ?string $end): Carbon
    {
        $tz = 'Europe/Bucharest';
        foreach ([$start, $end] as $value) {
            if (! $value) {
                continue;
            }

            try {
                return Carbon::parse($value, $tz);
            } catch (\Throwable $e) {
                // fallthrough
            }
        }

        return Carbon::now($tz);
    }

    private function monthColumn(int $month): ?string
    {
        return match ($month) {
            1 => 'jan',
            2 => 'feb',
            3 => 'mar',
            4 => 'apr',
            5 => 'may',
            6 => 'jun',
            7 => 'jul',
            8 => 'aug',
            9 => 'sep',
            10 => 'oct',
            11 => 'nov',
            12 => 'dec',
            default => null,
        };
    }

    private function parseCalendarValue(mixed $raw): float
    {
        if ($raw === null) {
            return 0.0;
        }

        $value = trim((string) $raw);

        if ($value === '') {
            return 0.0;
        }

        $sign = 1.0;

        if (str_starts_with($value, '-')) {
            $sign = -1.0;
            $value = substr($value, 1);
        } elseif (str_starts_with($value, '+')) {
            $value = substr($value, 1);
        }

        $value = rtrim($value, '%');
        $value = str_replace(',', '.', $value);
        $value = preg_replace('/\s+/', '', $value);

        if ($value === '' || ! is_numeric($value)) {
            return 0.0;
        }

        $number = (float) $value;

        if ($number == 0.0) {
            return 0.0;
        }

        return $sign * $number;
    }

    /**
     * @return array{base: ?float, percent: ?float, flat: float}
     */
    private function interpretCalendarStructuredValue(?string $raw, int $days, float $baseRate): array
    {
        if ($raw === null) {
            return ['base' => null, 'percent' => null, 'flat' => 0.0];
        }

        $trimmed = trim($raw);
        if ($trimmed === '' || ! $this->looksLikeJson($trimmed)) {
            return ['base' => null, 'percent' => null, 'flat' => 0.0];
        }

        $decoded = json_decode($trimmed, true);
        if (json_last_error() !== JSON_ERROR_NONE || ! is_array($decoded)) {
            return ['base' => null, 'percent' => null, 'flat' => 0.0];
        }

        $base = null;
        $percent = null;
        $flat = 0.0;

        if (array_key_exists('base', $decoded)) {
            $candidate = $this->normalizeNumeric($decoded['base']);
            if ($candidate !== null) {
                $base = $candidate;
            }
        }

        if (array_key_exists('price', $decoded)) {
            $candidate = $this->normalizeNumeric($decoded['price']);
            if ($candidate !== null) {
                $base = $candidate;
            }
        }

        if (array_key_exists('prices', $decoded)) {
            $selected = $this->selectStructuredValue($decoded['prices'], $days);
            $candidate = $this->normalizeNumeric($selected);
            if ($candidate !== null) {
                $base = $candidate;
            }
        }

        foreach (['discounts' => true, 'discount' => false] as $key => $isCollection) {
            if (! array_key_exists($key, $decoded)) {
                continue;
            }

            $value = $decoded[$key];
            $selected = $isCollection ? $this->selectStructuredValue($value, $days) : $value;
            $adjustment = $this->normalizeAdjustment($selected);
            if (! $adjustment) {
                continue;
            }

            if ($adjustment['type'] === 'percent') {
                $percent = ($percent ?? 0.0) - $adjustment['amount'];
            } else {
                $flat -= $adjustment['amount'];
            }
        }

        foreach (['surcharges' => true, 'surcharge' => false, 'adjustments' => true, 'adjustment' => false] as $key => $isCollection) {
            if (! array_key_exists($key, $decoded)) {
                continue;
            }

            $value = $decoded[$key];
            $selected = $isCollection ? $this->selectStructuredValue($value, $days) : $value;
            $adjustment = $this->normalizeAdjustment($selected);
            if (! $adjustment) {
                continue;
            }

            if ($adjustment['type'] === 'percent') {
                $percent = ($percent ?? 0.0) + $adjustment['amount'];
            } else {
                $flat += $adjustment['amount'];
            }
        }

        foreach (['percent', 'percentage'] as $key) {
            if (! array_key_exists($key, $decoded)) {
                continue;
            }

            $adjustment = $this->normalizeAdjustment([
                'type' => 'percent',
                'value' => $decoded[$key],
            ]);

            if (! $adjustment) {
                continue;
            }

            $percent = ($percent ?? 0.0) + $adjustment['amount'];
        }

        foreach (['flat', 'amount'] as $key) {
            if (! array_key_exists($key, $decoded)) {
                continue;
            }

            $adjustment = $this->normalizeAdjustment([
                'type' => 'flat',
                'value' => $decoded[$key],
            ]);

            if (! $adjustment) {
                continue;
            }

            $flat += $adjustment['amount'];
        }

        return [
            'base' => $base,
            'percent' => $percent,
            'flat' => $flat,
        ];
    }

    private function selectStructuredValue(mixed $config, int $days)
    {
        if (! is_array($config)) {
            return $config;
        }

        $fallback = null;
        $ranges = [];

        foreach ($config as $key => $value) {
            if (is_int($key) && ! is_array($value)) {
                if ($key === $days) {
                    return $value;
                }

                $ranges[] = [$key, $key, $value];

                continue;
            }

            if (is_string($key)) {
                $normalized = strtolower(trim($key));

                if ($normalized === (string) $days) {
                    return $value;
                }

                if ($normalized === '' || in_array($normalized, ['default', '*', 'else'], true)) {
                    $fallback = $value;

                    continue;
                }

                [$min, $max] = $this->parseRangeKey($normalized);
                if ($min === null) {
                    continue;
                }

                $ranges[] = [$min, $max, $value];

                continue;
            }

            if (! is_array($value)) {
                if ($fallback === null) {
                    $fallback = $value;
                }

                continue;
            }

            if (! empty($value['default'])) {
                $fallback = $value['value'] ?? $value['price'] ?? $value;

                continue;
            }

            $min = $value['min'] ?? $value['from'] ?? $value['start'] ?? $value['days'] ?? null;
            $max = $value['max'] ?? $value['to'] ?? $value['end'] ?? ($value['days'] ?? null);

            if (isset($value['range']) && is_string($value['range'])) {
                [$min, $max] = $this->parseRangeKey(strtolower(trim($value['range'])));
            }

            if ($min === null && is_int($key)) {
                $min = $key;

                if ($max === null) {
                    $max = $key;
                }
            }

            if ($min === null) {
                continue;
            }

            $ranges[] = [
                (int) $min,
                $max !== null ? (int) $max : null,
                $value,
            ];
        }

        $best = null;
        $bestWeight = PHP_INT_MAX;

        foreach ($ranges as [$min, $max, $value]) {
            if ($days < $min) {
                continue;
            }

            if ($max !== null && $days > $max) {
                continue;
            }

            $weight = $this->rangeWeight($min, $max);
            if ($weight < $bestWeight) {
                $bestWeight = $weight;
                $best = $value;
            }
        }

        if ($best !== null) {
            return $best;
        }

        return $fallback;
    }

    private function parseRangeKey(string $key): array
    {
        if (preg_match('/^(\d+)$/', $key, $m)) {
            $value = (int) $m[1];

            return [$value, $value];
        }

        if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $key, $m)) {
            $min = (int) $m[1];
            $max = (int) $m[2];

            if ($max < $min) {
                [$min, $max] = [$max, $min];
            }

            return [$min, $max];
        }

        if (preg_match('/^(\d+)\+$/', $key, $m)) {
            return [(int) $m[1], null];
        }

        if (preg_match('/^>=\s*(\d+)$/', $key, $m)) {
            return [(int) $m[1], null];
        }

        if (preg_match('/^>\s*(\d+)$/', $key, $m)) {
            return [((int) $m[1]) + 1, null];
        }

        if (preg_match('/^<=\s*(\d+)$/', $key, $m)) {
            return [1, (int) $m[1]];
        }

        if (preg_match('/^<\s*(\d+)$/', $key, $m)) {
            return [1, max(0, ((int) $m[1]) - 1)];
        }

        return [null, null];
    }

    private function rangeWeight(int $min, ?int $max): int
    {
        if ($max === null) {
            return 100000 - $min;
        }

        if ($max === $min) {
            return -100000 + $min;
        }

        return ($max - $min) * 1000 + $min;
    }

    private function normalizeNumeric(mixed $value): ?float
    {
        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        if (is_string($value)) {
            $trimmed = trim($value);
            if ($trimmed === '') {
                return null;
            }

            $normalized = str_replace(',', '.', $trimmed);

            return is_numeric($normalized) ? (float) $normalized : null;
        }

        if (is_array($value)) {
            foreach (['value', 'price', 'rate', 'amount'] as $key) {
                if (array_key_exists($key, $value)) {
                    $candidate = $this->normalizeNumeric($value[$key]);
                    if ($candidate !== null) {
                        return $candidate;
                    }
                }
            }
        }

        return null;
    }

    private function normalizeAdjustment(mixed $value): ?array
    {
        if (is_array($value) && isset($value['type'], $value['value'])) {
            $type = strtolower((string) $value['type']);
            $amount = $value['value'];
        } elseif (is_array($value) && isset($value['type'], $value['amount'])) {
            $type = strtolower((string) $value['type']);
            $amount = $value['amount'];
        } elseif (is_array($value) && isset($value['percent'])) {
            $type = 'percent';
            $amount = $value['percent'];
        } elseif (is_array($value) && isset($value['flat'])) {
            $type = 'flat';
            $amount = $value['flat'];
        } elseif (is_array($value) && array_key_exists('value', $value)) {
            $type = null;
            $amount = $value['value'];
        } else {
            $type = null;
            $amount = $value;
        }

        if (is_string($amount)) {
            $trimmed = trim($amount);
            if ($trimmed === '') {
                return null;
            }

            if ($type === null && str_ends_with($trimmed, '%')) {
                $type = 'percent';
                $trimmed = substr($trimmed, 0, -1);
            }

            $normalized = str_replace(',', '.', $trimmed);

            if (! is_numeric($normalized)) {
                return null;
            }

            $amount = (float) $normalized;
        } elseif (is_numeric($amount)) {
            $amount = (float) $amount;
        } else {
            return null;
        }

        if ($type === null) {
            $type = 'flat';
        }

        if (! in_array($type, ['flat', 'percent'], true)) {
            return null;
        }

        return ['type' => $type, 'amount' => $amount];
    }

    private function looksLikeJson(string $value): bool
    {
        $value = ltrim($value);
        if ($value === '') {
            return false;
        }

        $first = $value[0];

        return $first === '{' || $first === '[';
    }

    private function isAssoc(array $array): bool
    {
        if ($array === []) {
            return false;
        }

        return array_keys($array) !== range(0, count($array) - 1);
    }
}
