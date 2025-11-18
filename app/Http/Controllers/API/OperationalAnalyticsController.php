<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCashflow;
use Carbon\Carbon;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OperationalAnalyticsController extends Controller
{
    private const MAINTENANCE_EXPENSE_TYPES = ['car'];

    /**
     * @var string[]
     */
    private array $activeBookingStatuses = [
        Booking::ST_RESERVED,
        Booking::ST_COMPLETED,
        Booking::ST_WAITING_ADVANCE_PAYMENT,
    ];

    /**
     * @var array<string, int>
     */
    private array $fleetPeriodDaysCache = [];

    /**
     * @var array<string, array<int, float>>
     */
    private array $maintenanceTotalsByCarCache = [];

    /**
     * @var array<string, array<int, array{in: float, out: float}>>
     */
    private array $cashflowTotalsByCarCache = [];

    public function overview(Request $request): JsonResponse
    {
        [$rangeStart, $rangeEnd] = $this->resolveDateRange($request);

        $carCount = (int) Car::count();

        $bookings = $this->activeBookings($rangeStart, $rangeEnd)
            ->get(['car_id', 'rental_start_date', 'rental_end_date']);
        $durationStats = $this->computeDurationStats($bookings, $rangeStart, $rangeEnd);

        $fleetPeriodDays = $durationStats['period_days'] ?: $this->getFleetPeriodDays($rangeStart, $rangeEnd);
        $totalDaysAvailable = ($carCount > 0 && $fleetPeriodDays > 0) ? $carCount * $fleetPeriodDays : 0;
        $daysReserved = $durationStats['total_days_reserved'];

        $fleetUtilizationRate = $totalDaysAvailable > 0
            ? round(($daysReserved / $totalDaysAvailable) * 100, 2)
            : 0.0;

        $idleTimeAvg = $carCount > 0
            ? round(max($totalDaysAvailable - $daysReserved, 0) / $carCount, 2)
            : 0.0;

        $maintenanceCostAvg = $carCount > 0
            ? round($this->getTotalMaintenanceCost($rangeStart, $rangeEnd) / $carCount, 2)
            : 0.0;

        $totalKmDriven = (int) round((float) (Car::sum('mileage') ?? 0));

        return response()->json([
            'fleet_utilization_rate' => $fleetUtilizationRate,
            'average_idle_time' => $idleTimeAvg,
            'maintenance_cost_avg' => $maintenanceCostAvg,
            'total_km_driven' => $totalKmDriven,
        ]);
    }

    public function carDetails(Request $request, int $id): JsonResponse
    {
        [$rangeStart, $rangeEnd] = $this->resolveDateRange($request);

        $car = Car::query()->findOrFail($id);

        $bookings = $this->activeBookings($rangeStart, $rangeEnd)
            ->where('car_id', $car->id)
            ->get(['rental_start_date', 'rental_end_date', 'total']);

        $durationStats = $this->computeDurationStats($bookings, $rangeStart, $rangeEnd);

        $reservationCount = $bookings->count();
        $totalRevenue = $bookings->sum(fn (Booking $booking) => (float) $booking->total);

        $averageRevenue = $reservationCount > 0 ? round($totalRevenue / $reservationCount, 2) : 0.0;

        $maintenanceCost = round($this->getMaintenanceTotalsByCar($rangeStart, $rangeEnd)[$car->id] ?? 0.0, 2);

        $cashflow = $this->getCashflowTotalsByCar($rangeStart, $rangeEnd)[$car->id] ?? ['in' => 0.0, 'out' => 0.0];
        $netProfit = round(($totalRevenue + ($cashflow['in'] ?? 0.0)) - ($cashflow['out'] ?? 0.0), 2);

        $availabilityDays = max($this->getFleetPeriodDays($rangeStart, $rangeEnd), $durationStats['period_days']);
        $utilization = ($availabilityDays > 0)
            ? round(($durationStats['total_days_reserved'] / $availabilityDays) * 100, 2)
            : 0.0;

        return response()->json([
            'car_id' => $car->id,
            'name' => $car->license_plate ?: $car->name,
            'utilization_rate' => $utilization,
            'total_reservations' => $reservationCount,
            'average_revenue' => $averageRevenue,
            'maintenance_cost' => $maintenanceCost,
            'net_profit' => $netProfit,
        ]);
    }

    public function topCars(Request $request): JsonResponse
    {
        [$rangeStart, $rangeEnd] = $this->resolveDateRange($request);

        $cars = Car::query()->select('id', 'name', 'license_plate')->get();

        $bookings = $this->activeBookings($rangeStart, $rangeEnd)
            ->get(['car_id', 'rental_start_date', 'rental_end_date', 'total']);
        $durationStats = $this->computeDurationStats($bookings, $rangeStart, $rangeEnd);
        $perCarDays = $durationStats['per_car_days'];
        $fleetPeriodDays = max($this->getFleetPeriodDays($rangeStart, $rangeEnd), $durationStats['period_days']);

        $bookingGroups = $bookings->groupBy('car_id');
        $maintenanceTotals = $this->getMaintenanceTotalsByCar($rangeStart, $rangeEnd);
        $cashflowTotals = $this->getCashflowTotalsByCar($rangeStart, $rangeEnd);

        $results = $cars->map(function (Car $car) use (
            $perCarDays,
            $fleetPeriodDays,
            $bookingGroups,
            $maintenanceTotals,
            $cashflowTotals
        ) {
            /** @var EloquentCollection<int, Booking> $carBookings */
            $carBookings = $bookingGroups->get($car->id, collect());

            $reservations = $carBookings->count();
            $totalRevenue = $carBookings->sum(fn (Booking $booking) => (float) $booking->total);

            $daysReserved = $perCarDays[$car->id] ?? 0;
            $availabilityDays = $fleetPeriodDays > 0 ? $fleetPeriodDays : ($daysReserved > 0 ? $daysReserved : 0);
            $utilizationRate = $availabilityDays > 0
                ? round(($daysReserved / $availabilityDays) * 100, 2)
                : 0.0;

            $cashflow = $cashflowTotals[$car->id] ?? ['in' => 0.0, 'out' => 0.0];

            $netProfit = round(($totalRevenue + ($cashflow['in'] ?? 0.0)) - ($cashflow['out'] ?? 0.0), 2);

            return [
                'car_id' => $car->id,
                'name' => $car->license_plate ?: $car->name,
                'net_profit' => $netProfit,
                'utilization_rate' => $utilizationRate,
                'total_reservations' => $reservations,
                'average_revenue' => $reservations > 0 ? round($totalRevenue / $reservations, 2) : 0.0,
                'maintenance_cost' => round($maintenanceTotals[$car->id] ?? 0.0, 2),
            ];
        })
            ->sortByDesc('net_profit')
            ->take(10)
            ->values();

        return response()->json($results);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder|QueryBuilder
     */
    private function activeBookings(?Carbon $rangeStart = null, ?Carbon $rangeEnd = null)
    {
        $query = Booking::query()
            ->whereIn('status', $this->activeBookingStatuses)
            ->whereNotNull('rental_start_date')
            ->whereNotNull('rental_end_date');

        return $this->applyBookingDateFilter($query, $rangeStart, $rangeEnd);
    }

    /**
     * @param Collection<int, Booking> $bookings
     *
     * @return array{
     *     total_days_reserved: int,
     *     per_car_days: array<int, int>,
     *     period_days: int
     * }
     */
    private function computeDurationStats(Collection $bookings, ?Carbon $rangeStart = null, ?Carbon $rangeEnd = null): array
    {
        $totalDaysReserved = 0;
        $perCarDays = [];
        $startDates = [];
        $endDates = [];

        foreach ($bookings as $booking) {
            if (! $booking->rental_start_date || ! $booking->rental_end_date) {
                continue;
            }

            $start = Carbon::parse($booking->rental_start_date);
            $end = Carbon::parse($booking->rental_end_date);

            if ($rangeStart && $start->lessThan($rangeStart)) {
                $start = $rangeStart->copy();
            }

            if ($rangeEnd && $end->greaterThan($rangeEnd)) {
                $end = $rangeEnd->copy();
            }

            if ($end->lessThan($start)) {
                [$start, $end] = [$end, $start];
            }

            if ($end->lessThan($start)) {
                continue;
            }

            $duration = $start->diffInDays($end);
            if ($duration === 0) {
                $duration = 1;
            }

            $totalDaysReserved += $duration;
            if ($booking->car_id) {
                $perCarDays[$booking->car_id] = ($perCarDays[$booking->car_id] ?? 0) + $duration;
            }

            $startDates[] = $start;
            $endDates[] = $end;
        }

        $periodDays = 0;
        if (! empty($startDates) && ! empty($endDates)) {
            /** @var Carbon $minStart */
            $minStart = collect($startDates)
                ->sortBy(fn (Carbon $date) => $date->getTimestamp())
                ->first();
            /** @var Carbon $maxEnd */
            $maxEnd = collect($endDates)
                ->sortByDesc(fn (Carbon $date) => $date->getTimestamp())
                ->first();

            if ($maxEnd->greaterThanOrEqualTo($minStart)) {
                $periodDays = $minStart->diffInDays($maxEnd);
                if ($periodDays === 0) {
                    $periodDays = 1;
                }
            }
        }

        return [
            'total_days_reserved' => $totalDaysReserved,
            'per_car_days' => $perCarDays,
            'period_days' => $periodDays,
        ];
    }

    private function getFleetPeriodDays(?Carbon $rangeStart = null, ?Carbon $rangeEnd = null): int
    {
        $cacheKey = $this->buildCacheKey($rangeStart, $rangeEnd);

        if (isset($this->fleetPeriodDaysCache[$cacheKey])) {
            return $this->fleetPeriodDaysCache[$cacheKey];
        }

        if ($rangeStart && $rangeEnd) {
            $days = $rangeStart->diffInDays($rangeEnd);
            if ($days === 0) {
                $days = 1;
            }

            return $this->fleetPeriodDaysCache[$cacheKey] = $days;
        }

        $query = $this->activeBookings($rangeStart, $rangeEnd);
        $firstStart = (clone $query)->min('rental_start_date');
        $lastEnd = (clone $query)->max('rental_end_date');

        if (! $firstStart || ! $lastEnd) {
            return $this->fleetPeriodDaysCache[$cacheKey] = 0;
        }

        $start = Carbon::parse($firstStart);
        $end = Carbon::parse($lastEnd);

        if ($end->lessThan($start)) {
            [$start, $end] = [$end, $start];
        }

        $days = $start->diffInDays($end);
        if ($days === 0) {
            $days = 1;
        }

        return $this->fleetPeriodDaysCache[$cacheKey] = $days;
    }

    /**
     * @return array<int, float>
     */
    private function getMaintenanceTotalsByCar(?Carbon $rangeStart = null, ?Carbon $rangeEnd = null): array
    {
        $cacheKey = $this->buildCacheKey($rangeStart, $rangeEnd);

        if (isset($this->maintenanceTotalsByCarCache[$cacheKey])) {
            return $this->maintenanceTotalsByCarCache[$cacheKey];
        }

        $rows = CarCashflow::query()
            ->selectRaw('car_id, SUM(total_amount) as total')
            ->whereNotNull('car_id')
            ->where(function ($query) {
                $query->where('direction', 'expense')
                    ->orWhereRaw('LOWER(direction) = ?', ['out']);
            })
            ->whereIn('expense_type', self::MAINTENANCE_EXPENSE_TYPES)
            ->when($rangeStart, fn ($query) => $query->where('occurred_on', '>=', $rangeStart))
            ->when($rangeEnd, fn ($query) => $query->where('occurred_on', '<=', $rangeEnd))
            ->groupBy('car_id')
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $totals[(int) $row->car_id] = (float) $row->total;
        }

        return $this->maintenanceTotalsByCarCache[$cacheKey] = $totals;
    }

    private function getTotalMaintenanceCost(?Carbon $rangeStart = null, ?Carbon $rangeEnd = null): float
    {
        return array_sum($this->getMaintenanceTotalsByCar($rangeStart, $rangeEnd));
    }

    /**
     * @return array<int, array{in: float, out: float}>
     */
    private function getCashflowTotalsByCar(?Carbon $rangeStart = null, ?Carbon $rangeEnd = null): array
    {
        $cacheKey = $this->buildCacheKey($rangeStart, $rangeEnd);

        if (isset($this->cashflowTotalsByCarCache[$cacheKey])) {
            return $this->cashflowTotalsByCarCache[$cacheKey];
        }

        $rows = CarCashflow::query()
            ->selectRaw("car_id, LOWER(direction) as direction, SUM(total_amount) as total")
            ->whereNotNull('car_id')
            ->when($rangeStart, fn ($query) => $query->where('occurred_on', '>=', $rangeStart))
            ->when($rangeEnd, fn ($query) => $query->where('occurred_on', '<=', $rangeEnd))
            ->groupBy('car_id', DB::raw('LOWER(direction)'))
            ->get();

        $totals = [];
        foreach ($rows as $row) {
            $carId = (int) $row->car_id;
            $direction = match ($row->direction) {
                'income' => 'in',
                'expense' => 'out',
                'in' => 'in',
                'out' => 'out',
                default => null,
            };

            if ($direction === null) {
                continue;
            }

            if (! isset($totals[$carId])) {
                $totals[$carId] = ['in' => 0.0, 'out' => 0.0];
            }

            $totals[$carId][$direction] = (float) $row->total;
        }

        return $this->cashflowTotalsByCarCache[$cacheKey] = $totals;
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function resolveDateRange(Request $request): array
    {
        $data = $request->validate([
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ]);

        $start = isset($data['start_date'])
            ? Carbon::parse($data['start_date'])->startOfDay()
            : null;
        $end = isset($data['end_date'])
            ? Carbon::parse($data['end_date'])->endOfDay()
            : null;

        return [$start, $end];
    }

    /**
     * @param \Illuminate\Database\Eloquent\Builder|QueryBuilder $query
     *
     * @return \Illuminate\Database\Eloquent\Builder|QueryBuilder
     */
    private function applyBookingDateFilter($query, ?Carbon $rangeStart, ?Carbon $rangeEnd)
    {
        if ($rangeStart && $rangeEnd) {
            $query->where(function ($inner) use ($rangeStart, $rangeEnd) {
                $startString = $rangeStart->toDateTimeString();
                $endString = $rangeEnd->toDateTimeString();

                $inner->whereBetween('rental_start_date', [$startString, $endString])
                    ->orWhereBetween('rental_end_date', [$startString, $endString])
                    ->orWhere(function ($overlap) use ($startString, $endString) {
                        $overlap->where('rental_start_date', '<=', $startString)
                            ->where('rental_end_date', '>=', $endString);
                    });
            });
        } elseif ($rangeStart) {
            $query->where('rental_end_date', '>=', $rangeStart->toDateTimeString());
        } elseif ($rangeEnd) {
            $query->where('rental_start_date', '<=', $rangeEnd->toDateTimeString());
        }

        return $query;
    }

    private function buildCacheKey(?Carbon $rangeStart, ?Carbon $rangeEnd): string
    {
        return ($rangeStart ? $rangeStart->toIso8601String() : 'null')
            .'|'.($rangeEnd ? $rangeEnd->toIso8601String() : 'null');
    }
}
