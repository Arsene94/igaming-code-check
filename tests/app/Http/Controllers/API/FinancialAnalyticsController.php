<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCategory;
use App\Models\CarCashflow;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FinancialAnalyticsController extends Controller
{
    /**
     * @var string[]
     */
    private array $relevantBookingStatuses = [
        Booking::ST_RESERVED,
        Booking::ST_COMPLETED,
    ];

    private ?string $acquisitionColumn = null;

    public function summary(Request $request): JsonResponse
    {
        [$rangeStart, $rangeEnd] = $this->resolveDateRange($request);

        $totalRevenue = (float) $this->applyBookingDateFilter(
            Booking::query()->whereIn('status', $this->relevantBookingStatuses),
            $rangeStart,
            $rangeEnd
        )->sum('total');

        $totalExpenses = (float) $this->applyCashflowDateFilter(
            CarCashflow::query()->where(function ($query) {
                $query->where('direction', 'expense')
                    ->orWhereRaw('LOWER(direction) = ?', ['out']);
            }),
            $rangeStart,
            $rangeEnd
        )->sum('total_amount');

        $netProfit = $totalRevenue - $totalExpenses;

        $totalInvestment = $this->getTotalAcquisitionCost();

        $roi = $totalInvestment > 0
            ? round(($netProfit / $totalInvestment) * 100, 2)
            : 0.0;

        return response()->json([
            'total_revenue' => round($totalRevenue, 2),
            'total_expenses' => round($totalExpenses, 2),
            'net_profit' => round($netProfit, 2),
            'ROI' => $roi,
        ]);
    }

    public function car(Request $request, int $id): JsonResponse
    {
        [$rangeStart, $rangeEnd] = $this->resolveDateRange($request);

        $car = Car::query()->findOrFail($id);

        $revenue = (float) $this->applyBookingDateFilter(
            Booking::query()
                ->where('car_id', $car->id)
                ->whereIn('status', $this->relevantBookingStatuses),
            $rangeStart,
            $rangeEnd
        )->sum('total');

        $expenses = (float) $this->applyCashflowDateFilter(
            CarCashflow::query()
                ->where('car_id', $car->id)
                ->where(function ($query) {
                    $query->where('direction', 'expense')
                        ->orWhereRaw('LOWER(direction) = ?', ['out']);
                })
                ->where(function ($query) {
                    $query->where('expense_type', 'car')
                        ->orWhereNull('expense_type');
                }),
            $rangeStart,
            $rangeEnd
        )->sum('total_amount');

        $netProfit = $revenue - $expenses;

        $acquisitionCost = $this->getCarAcquisitionCost($car);

        $roi = $acquisitionCost > 0
            ? round(($netProfit / $acquisitionCost) * 100, 2)
            : 0.0;

        return response()->json([
            'car_id' => $car->id,
            'name' => $car->name,
            'total_revenue' => round($revenue, 2),
            'total_expenses' => round($expenses, 2),
            'net_profit' => round($netProfit, 2),
            'ROI' => $roi,
        ]);
    }

    public function categories(Request $request): JsonResponse
    {
        [$rangeStart, $rangeEnd] = $this->resolveDateRange($request);

        $categories = CarCategory::query()
            ->select('id', 'name')
            ->orderBy('name')
            ->get();

        $bookingsByCar = $this->applyBookingDateFilter(
            Booking::query()
                ->select('car_id', DB::raw('SUM(total) as revenue'))
                ->whereIn('status', $this->relevantBookingStatuses),
            $rangeStart,
            $rangeEnd
        )
            ->groupBy('car_id')
            ->pluck('revenue', 'car_id')
            ->map(fn ($value) => (float) $value);

        $expensesByCar = $this->applyCashflowDateFilter(
            CarCashflow::query()
                ->select('car_id', DB::raw('SUM(total_amount) as total'))
                ->whereNotNull('car_id')
                ->where(function ($query) {
                    $query->where('direction', 'expense')
                        ->orWhereRaw('LOWER(direction) = ?', ['out']);
                })
                ->where(function ($query) {
                    $query->where('expense_type', 'car')
                        ->orWhereNull('expense_type');
                }),
            $rangeStart,
            $rangeEnd
        )
            ->groupBy('car_id')
            ->pluck('total', 'car_id')
            ->map(fn ($value) => (float) $value);

        $acquisitionByCar = $this->getAcquisitionCostByCar();

        $pivot = DB::table('dacars_cars_categories')
            ->select('dacars_car_category_id as category_id', 'dacars_car_id as car_id')
            ->get()
            ->groupBy('category_id');

        $results = $categories->map(function (CarCategory $category) use (
            $pivot,
            $bookingsByCar,
            $expensesByCar,
            $acquisitionByCar
        ) {
            $carIds = $pivot->get($category->id, collect())
                ->pluck('car_id')
                ->map(fn ($id) => (int) $id);

            if ($carIds->isEmpty()) {
                return [
                    'category_id' => $category->id,
                    'name' => $category->name,
                    'car_count' => 0,
                    'total_revenue' => 0.0,
                    'total_expenses' => 0.0,
                    'net_profit' => 0.0,
                    'ROI' => 0.0,
                ];
            }

            $revenue = $carIds->sum(fn ($carId) => $bookingsByCar->get($carId, 0.0));
            $expenses = $carIds->sum(fn ($carId) => $expensesByCar->get($carId, 0.0));
            $netProfit = $revenue - $expenses;
            $investment = $carIds->sum(fn ($carId) => $acquisitionByCar->get($carId, 0.0));

            $roi = $investment > 0 ? round(($netProfit / $investment) * 100, 2) : 0.0;

            return [
                'category_id' => $category->id,
                'name' => $category->name,
                'car_count' => $carIds->count(),
                'total_revenue' => round($revenue, 2),
                'total_expenses' => round($expenses, 2),
                'net_profit' => round($netProfit, 2),
                'ROI' => $roi,
            ];
        });

        return response()->json($results->values());
    }

    private function getTotalAcquisitionCost(): float
    {
        $column = $this->getAcquisitionColumn();

        if ($column === null) {
            return 0.0;
        }

        return (float) Car::query()->sum($column);
    }

    private function getCarAcquisitionCost(Car $car): float
    {
        $column = $this->getAcquisitionColumn();

        if ($column === null) {
            return 0.0;
        }

        return (float) ($car->{$column} ?? 0.0);
    }

    private function getAcquisitionCostByCar(): Collection
    {
        $column = $this->getAcquisitionColumn();

        if ($column === null) {
            return collect();
        }

        return Car::query()
            ->select('id', $column)
            ->get()
            ->pluck($column, 'id')
            ->map(fn ($value) => (float) $value);
    }

    private function getAcquisitionColumn(): ?string
    {
        if ($this->acquisitionColumn !== null) {
            return $this->acquisitionColumn;
        }

        $this->acquisitionColumn = Schema::hasColumn('dacars_cars', 'acquisition_cost')
            ? 'acquisition_cost'
            : null;

        return $this->acquisitionColumn;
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
     * @param \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder $query
     *
     * @return \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     */
    private function applyBookingDateFilter($query, ?Carbon $rangeStart, ?Carbon $rangeEnd)
    {
        if ($rangeStart && $rangeEnd) {
            $startString = $rangeStart->toDateTimeString();
            $endString = $rangeEnd->toDateTimeString();

            $query->where(function ($inner) use ($startString, $endString) {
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

    /**
     * @param \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder $query
     *
     * @return \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     */
    private function applyCashflowDateFilter($query, ?Carbon $rangeStart, ?Carbon $rangeEnd)
    {
        if ($rangeStart && $rangeEnd) {
            $query->whereBetween('occurred_on', [
                $rangeStart->toDateTimeString(),
                $rangeEnd->toDateTimeString(),
            ]);
        } elseif ($rangeStart) {
            $query->where('occurred_on', '>=', $rangeStart->toDateTimeString());
        } elseif ($rangeEnd) {
            $query->where('occurred_on', '<=', $rangeEnd->toDateTimeString());
        }

        return $query;
    }
}
