<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Car;
use App\Models\CarCashflow;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MetricsController extends Controller
{
    private const MONTH_NAMES = [
        1 => 'Ianuarie',
        2 => 'Februarie',
        3 => 'Martie',
        4 => 'Aprilie',
        5 => 'Mai',
        6 => 'Iunie',
        7 => 'Iulie',
        8 => 'August',
        9 => 'Septembrie',
        10 => 'Octombrie',
        11 => 'Noiembrie',
        12 => 'Decembrie',
    ];

    private const MONTH_SHORT_NAMES = [
        1 => 'Ian',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mai',
        6 => 'Iun',
        7 => 'Iul',
        8 => 'Aug',
        9 => 'Sep',
        10 => 'Oct',
        11 => 'Nov',
        12 => 'Dec',
    ];

    private const QUARTER_ROMAN = [
        1 => 'I',
        2 => 'II',
        3 => 'III',
        4 => 'IV',
    ];

    private const CASHFLOW_EXCHANGE_RATE = 5.0;

    private const PRIMARY_CURRENCY = 'EUR';

    private const SECONDARY_CURRENCY = 'RON';

    private const EXPENSE_TYPE_BUCKET_MAP = [
        'car' => 'fleet',
        'fuel' => 'fleet',
        'parking_wash' => 'fleet',
        'house' => 'operations',
        'company_operations' => 'operations',
        'salary' => 'operations',
        'marketing' => 'marketing',
        'other' => 'other',
    ];

    /**
     * GET /admin/metrics/bookings-today?by=created|start|end&statuses=reserved,completed
     * "intrate azi" = by=created (implicit). Poți schimba cu by=start / by=end.
     */
    public function bookingsToday(Request $r)
    {
        $tz = config('app.timezone', 'Europe/Bucharest');
        $day = now($tz)->toDateString();

        $by = strtolower((string) $r->query('by', 'created'));
        $byMap = [
            'created' => 'created_at',
            'start' => 'rental_start_date',
            'end' => 'rental_end_date',
        ];
        $column = $byMap[$by] ?? 'created_at';

        // filtre status (implicit: pending,reserved,completed)
        $statusesParam = trim((string) $r->query('statuses', ''));
        $statuses = $statusesParam !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $statusesParam))))
            : [Booking::ST_PENDING, Booking::ST_RESERVED, Booking::ST_COMPLETED];

        $applyStatus = ! in_array('all', $statuses, true);

        $key = 'metrics:bookings-today:'.md5(json_encode([$day, $column, $statuses]));
        $count = Cache::remember($key, 60, function () use ($day, $column, $statuses, $applyStatus) {
            $q = Booking::query()->whereDate($column, $day);
            if ($applyStatus) {
                $q->whereIn('status', $statuses);
            }

            return (int) $q->count();
        });

        return response()->json([
            'date' => $day,
            'by' => array_search($column, $byMap, true) ?: 'created',
            'statuses' => $applyStatus ? $statuses : 'all',
            'count' => $count,
        ]);
    }

    /**
     * GET /admin/metrics/cars-total?status=available
     * Dacă trimiți ?status=available, numără doar cele disponibile.
     */
    public function carsTotal(Request $r)
    {
        $status = $r->query('status');

        $key = 'metrics:cars-total:'.md5((string) $status);
        $count = Cache::remember($key, 60, function () use ($status) {
            $q = Car::query();
            if ($status !== null && $status !== '') {
                $q->where('status', $status);
            }

            return (int) $q->count();
        });

        return response()->json([
            'status' => $status ?: 'any',
            'count' => $count,
        ]);
    }

    /**
     * GET /admin/metrics/bookings-total?statuses=reserved,completed
     * Implicit: pending,reserved,completed (excludem cancelled).
     * Poți pasa "all" pentru toate statusurile.
     */
    public function bookingsTotal(Request $r)
    {
        $statusesParam = trim((string) $r->query('statuses', ''));
        $statuses = $statusesParam !== ''
            ? array_values(array_filter(array_map('trim', explode(',', $statusesParam))))
            : [Booking::ST_PENDING, Booking::ST_RESERVED, Booking::ST_COMPLETED];

        $applyStatus = ! in_array('all', $statuses, true);

        $key = 'metrics:bookings-total:'.md5(json_encode([$statuses, $applyStatus]));
        $count = Cache::remember($key, 60, function () use ($statuses, $applyStatus) {
            $q = Booking::query();
            if ($applyStatus) {
                $q->whereIn('status', $statuses);
            }

            return (int) $q->count();
        });

        return response()->json([
            'statuses' => $applyStatus ? $statuses : 'all',
            'count' => $count,
        ]);
    }

    public function reportsOverview(Request $r)
    {
        $validated = $r->validate([
            'week_start' => ['nullable', 'date'],
            'quarter' => ['nullable', 'regex:/^\d{4}-Q[1-4]$/'],
            'timezone' => ['nullable', 'string'],
        ]);

        $timezone = $validated['timezone'] ?? config('app.timezone', 'Europe/Bucharest');
        $weekStart = isset($validated['week_start'])
            ? Carbon::parse($validated['week_start'], $timezone)->startOfDay()
            : now($timezone)->startOfWeek(Carbon::MONDAY);
        $weekEnd = (clone $weekStart)->addDays(6);
        $previousWeekStart = (clone $weekStart)->subWeek();
        $previousWeekEnd = (clone $previousWeekStart)->addDays(6);

        $quarterCode = $validated['quarter'] ?? $this->formatQuarterCode($weekStart);
        $quarterStart = $this->resolveQuarterStart($quarterCode, $timezone);
        $comparisonQuarterCode = $this->formatQuarterCode((clone $quarterStart)->subYear());

        $currentWeekBookings = $this->countBookingsBetween($weekStart, $weekEnd);
        $previousWeekBookings = $this->countBookingsBetween($previousWeekStart, $previousWeekEnd);

        $currentWeekRevenue = $this->sumBookingTotalsBetween($weekStart, $weekEnd);
        $previousWeekRevenue = $this->sumBookingTotalsBetween($previousWeekStart, $previousWeekEnd);

        $currentFleetUtilization = $this->calculateFleetUtilization($weekStart, $weekEnd, $timezone);
        $previousFleetUtilization = $this->calculateFleetUtilization($previousWeekStart, $previousWeekEnd, $timezone);

        $chart = $this->buildQuarterChartFromData($quarterStart, $timezone);

        $currency = $this->resolveCurrency();
        $secondaryCurrency = self::SECONDARY_CURRENCY;

        return response()->json([
            'week' => [
                'start' => $weekStart->toDateString(),
                'end' => $weekEnd->toDateString(),
                'currency' => $currency,
                'currency_secondary' => $secondaryCurrency,
                'revenue' => $this->formatMonetaryComparison($currentWeekRevenue, $previousWeekRevenue),
                'bookings' => ['current' => $currentWeekBookings, 'previous' => $previousWeekBookings],
                'fleet_utilization' => [
                    'current' => $currentFleetUtilization,
                    'previous' => $previousFleetUtilization,
                ],
            ],
            'quarter' => [
                'code' => $quarterCode,
                'comparison_code' => $comparisonQuarterCode,
                'chart' => $chart,
            ],
            'links' => [
                ['slug' => 'weekly', 'title' => 'Raport săptămânal', 'href' => '/admin/reports/weekly'],
                ['slug' => 'monthly', 'title' => 'Raport lunar', 'href' => '/admin/reports/monthly'],
                ['slug' => 'quarterly', 'title' => 'Raport trimestrial', 'href' => '/admin/reports/quarterly'],
                ['slug' => 'annual', 'title' => 'Raport anual', 'href' => '/admin/reports/annual'],
            ],
        ]);
    }

    public function reportsWeekly(Request $r)
    {
        $validated = $r->validate([
            'start_date' => ['required', 'date'],
            'compare_with' => ['nullable', Rule::in(['previous_week', 'same_week_last_year', 'custom'])],
            'custom_compare_start' => ['nullable', 'date'],
            'timezone' => ['nullable', 'string'],
        ]);

        $timezone = $validated['timezone'] ?? config('app.timezone', 'Europe/Bucharest');
        $compareWith = $validated['compare_with'] ?? 'previous_week';

        if ($compareWith === 'custom' && empty($validated['custom_compare_start'])) {
            throw ValidationException::withMessages([
                'custom_compare_start' => 'Custom comparison start date is required when compare_with=custom.',
            ]);
        }

        $start = Carbon::parse($validated['start_date'], $timezone)->startOfDay();
        $end = (clone $start)->addDays(6);

        $comparisonStart = match ($compareWith) {
            'same_week_last_year' => (clone $start)->subYear(),
            'previous_week' => (clone $start)->subDays(7),
            'custom' => Carbon::parse($validated['custom_compare_start'], $timezone)->startOfDay(),
            default => (clone $start)->subDays(7),
        };
        $comparisonEnd = (clone $comparisonStart)->addDays(6);

        $currentWeekBookings = $this->bookingsBetween($start, $end);
        $comparisonWeekBookings = $this->bookingsBetween($comparisonStart, $comparisonEnd);

        $currentWeekRevenue = $this->sumBookingTotalsBetween($start, $end);
        $previousWeekRevenue = $this->sumBookingTotalsBetween($comparisonStart, $comparisonEnd);

        $yoyComparisonStart = (clone $start)->subYear();
        $yoyComparisonEnd = (clone $yoyComparisonStart)->addDays(6);
        $yoyWeekBookings = $this->bookingsBetween($yoyComparisonStart, $yoyComparisonEnd);
        $yoyWeekRevenue = $this->sumBookingTotalsBetween($yoyComparisonStart, $yoyComparisonEnd);

        $currentWeekBookingCount = $currentWeekBookings->count();
        $comparisonWeekBookingCount = $comparisonWeekBookings->count();
        $yoyWeekBookingCount = $yoyWeekBookings->count();

        $currentWeekCancellations = $this->countCancelledBookingsBetween($start, $end);
        $previousWeekCancellations = $this->countCancelledBookingsBetween($comparisonStart, $comparisonEnd);

        $averageDurationCurrent = $this->calculateAverageDuration($currentWeekBookings);
        $averageDurationPrevious = $this->calculateAverageDuration($comparisonWeekBookings);

        $currency = $this->resolveCurrency();
        $secondaryCurrency = self::SECONDARY_CURRENCY;

        $dailyRevenue = $this->buildDailyRevenueSeries($start, $comparisonStart, $timezone);

        $channelMix = $this->buildChannelMix($currentWeekBookings, $comparisonWeekBookings);

        $occupancyBySegment = $this->buildOccupancyBySegment(
            $start,
            $end,
            $comparisonStart,
            $comparisonEnd,
            $timezone
        );

        $lateReturns = $this->calculateLateReturnStats($timezone);

        $recommendations = $this->buildWeeklyRecommendations(
            $currentWeekRevenue,
            $previousWeekRevenue,
            $currentWeekBookingCount,
            $comparisonWeekBookingCount,
            $channelMix,
            $occupancyBySegment,
            $currentWeekCancellations,
            $averageDurationCurrent
        );

        return response()->json([
            'period' => [
                'start' => $start->toDateString(),
                'end' => $end->toDateString(),
                'comparison_start' => $comparisonStart->toDateString(),
                'comparison_end' => $comparisonEnd->toDateString(),
            ],
            'totals' => [
                'currency' => $currency,
                'currency_secondary' => $secondaryCurrency,
                'revenue' => $this->formatMonetaryComparison($currentWeekRevenue, $previousWeekRevenue),
                'bookings' => ['current' => $currentWeekBookingCount, 'previous' => $comparisonWeekBookingCount],
                'cancellations' => ['current' => $currentWeekCancellations, 'previous' => $previousWeekCancellations],
                'average_duration_days' => ['current' => $averageDurationCurrent, 'previous' => $averageDurationPrevious],
                'yoy' => [
                    'revenue_ratio' => $this->calculateGrowthRatio($currentWeekRevenue, $yoyWeekRevenue),
                    'bookings_current' => $currentWeekBookingCount,
                    'bookings_previous' => $yoyWeekBookingCount,
                ],
            ],
            'daily_revenue' => $dailyRevenue,
            'channel_mix' => $channelMix,
            'occupancy_by_segment' => $occupancyBySegment,
            'risk_indicators' => [
                'cancellation_rate' => $this->calculateCancellationRate($currentWeekCancellations, $currentWeekBookingCount),
                'late_returns_count' => $lateReturns['count'],
                'late_returns_value' => $this->convertRonToEur($lateReturns['value']),
                'late_returns_value_ron' => round($lateReturns['value'], 2),
            ],
            'recommendations' => $recommendations,
        ]);
    }

    public function reportsMonthly(Request $r)
    {
        $validated = $r->validate([
            'month' => ['required', 'date_format:Y-m'],
            'compare_with' => ['nullable', Rule::in(['previous_month', 'same_month_last_year', 'custom'])],
            'custom_compare' => ['nullable', 'date_format:Y-m'],
            'timezone' => ['nullable', 'string'],
        ]);

        $timezone = $validated['timezone'] ?? config('app.timezone', 'Europe/Bucharest');
        $compareWith = $validated['compare_with'] ?? 'previous_month';

        if ($compareWith === 'custom' && empty($validated['custom_compare'])) {
            throw ValidationException::withMessages([
                'custom_compare' => 'Custom comparison month is required when compare_with=custom.',
            ]);
        }

        $month = Carbon::createFromFormat('Y-m', $validated['month'], $timezone)->startOfMonth();

        $comparisonMonth = match ($compareWith) {
            'same_month_last_year' => (clone $month)->subYear(),
            'previous_month' => (clone $month)->subMonth(),
            'custom' => Carbon::createFromFormat('Y-m', $validated['custom_compare'], $timezone)->startOfMonth(),
            default => (clone $month)->subMonth(),
        };

        $monthEnd = (clone $month)->endOfMonth();
        $comparisonMonthEnd = (clone $comparisonMonth)->endOfMonth();
        $currentMonthBookings = $this->bookingsBetween($month, $monthEnd, ['car.categories']);
        $previousMonthBookings = $this->bookingsBetween($comparisonMonth, $comparisonMonthEnd, ['car.categories']);

        $currentRevenue = $this->sumBookingTotalsBetween($month, $monthEnd);
        $previousRevenue = $this->sumBookingTotalsBetween($comparisonMonth, $comparisonMonthEnd);

        $currentExpenses = $this->sumExpensesBetween($month, $monthEnd);
        $previousExpenses = $this->sumExpensesBetween($comparisonMonth, $comparisonMonthEnd);

        $currentProfit = $currentRevenue - $currentExpenses;
        $previousProfit = $previousRevenue - $previousExpenses;

        $averageDailyRateBreakdown = $this->calculateAverageDailyRateBreakdown($currentMonthBookings);
        $averageDailyRateCurrent = $averageDailyRateBreakdown['overall'];
        $averageDailyRatePerCar = $averageDailyRateBreakdown['per_car'];
        $averageDailyRatePrevious = $this->calculateAverageDailyRate($previousMonthBookings);
        $averageDailyRateCurrentRon = $this->convertEurToRon($averageDailyRateCurrent);
        $averageDailyRatePreviousRon = $this->convertEurToRon($averageDailyRatePrevious);

        $currentFleetUtilization = $this->calculateFleetUtilization($month, $monthEnd, $timezone);
        $previousFleetUtilization = $this->calculateFleetUtilization($comparisonMonth, $comparisonMonthEnd, $timezone);

        $corporateShare = $this->calculateCorporateShare($currentMonthBookings, $previousMonthBookings);

        $topCities = $this->buildTopCities($currentMonthBookings, $previousMonthBookings);

        $sixMonthTrend = $this->buildSixMonthTrend($month, $timezone);

        $customerMix = $this->buildCustomerMix($currentMonthBookings, $previousMonthBookings);

        $costStructure = $this->buildCostStructure(
            $month,
            $monthEnd,
            $comparisonMonth,
            $comparisonMonthEnd
        );

        $currency = $this->resolveCurrency();
        $secondaryCurrency = self::SECONDARY_CURRENCY;

        $focusAreas = $this->buildMonthlyFocusAreas(
            $currentRevenue,
            $previousRevenue,
            $currentFleetUtilization,
            $previousFleetUtilization,
            $corporateShare,
            $averageDailyRateCurrent,
            $averageDailyRatePrevious,
            $topCities,
            $costStructure,
            $customerMix,
            $currency,
            $secondaryCurrency
        );

        return response()->json([
            'period' => [
                'month' => $month->format('Y-m'),
                'label' => $this->formatMonthLabel($month),
                'comparison' => [
                    'month' => $comparisonMonth->format('Y-m'),
                    'label' => $this->formatMonthLabel($comparisonMonth),
                ],
            ],
            'financials' => [
                'currency' => $currency,
                'currency_secondary' => $secondaryCurrency,
                'revenue' => $this->formatMonetaryComparison($currentRevenue, $previousRevenue),
                'net_profit' => $this->formatMonetaryComparison($currentProfit, $previousProfit),
                'avg_daily_rate' => $this->formatMonetaryComparison(
                    $averageDailyRateCurrentRon,
                    $averageDailyRatePreviousRon
                ),
                'avg_daily_rate_per_car' => $averageDailyRatePerCar,
                'fleet_utilization' => ['current' => $currentFleetUtilization, 'previous' => $previousFleetUtilization],
            ],
            'bookings' => [
                'total' => ['current' => $currentMonthBookings->count(), 'previous' => $previousMonthBookings->count()],
                'corporate_share' => $corporateShare,
                'top_cities' => $topCities,
            ],
            'six_month_trend' => $sixMonthTrend,
            'customer_mix' => $customerMix,
            'cost_structure' => $costStructure,
            'focus_areas' => $focusAreas,
        ]);
    }

    public function reportsMonthlyCars(Request $r)
    {
        $validated = $r->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'car_id' => ['nullable', 'integer', 'exists:dacars_cars,id'],
            'timezone' => ['nullable', 'string'],
        ]);

        $timezone = $validated['timezone'] ?? config('app.timezone', 'Europe/Bucharest');
        $month = isset($validated['month'])
            ? Carbon::createFromFormat('Y-m', $validated['month'], $timezone)->startOfMonth()
            : now($timezone)->startOfMonth();
        $monthEnd = (clone $month)->endOfMonth();

        $carQuery = Car::query()->orderBy('name');
        if (! empty($validated['car_id'])) {
            $carQuery->where('id', $validated['car_id']);
        }

        $cars = $carQuery->get(['id', 'name', 'license_plate']);
        $report = $this->buildMonthlyCarUsageReport($month, $monthEnd, $timezone, $cars);

        $currency = $this->resolveCurrency();
        $secondaryCurrency = self::SECONDARY_CURRENCY;

        $totalDays = array_sum(array_column($report, 'days_rented'));
        $totalRevenueEur = array_sum(array_column($report, 'total_revenue'));
        $averageDailyRate = $totalDays > 0
            ? round($totalRevenueEur / $totalDays, 2)
            : 0.0;

        return response()->json([
            'period' => [
                'month' => $month->format('Y-m'),
                'label' => $this->formatMonthLabel($month),
            ],
            'filters' => [
                'car_id' => $validated['car_id'] ?? null,
            ],
            'currency' => $currency,
            'currency_secondary' => $secondaryCurrency,
            'summary' => [
                'total_days_rented' => $totalDays,
                'total_revenue' => [
                    'eur' => round($totalRevenueEur, 2),
                    'ron' => $this->convertEurToRon($totalRevenueEur),
                ],
                'average_daily_rate' => [
                    'eur' => $averageDailyRate,
                    'ron' => $this->convertEurToRon($averageDailyRate),
                ],
            ],
            'cars' => $report,
        ]);
    }

    public function reportsQuarterly(Request $r)
    {
        $validated = $r->validate([
            'quarter' => ['required', 'regex:/^\d{4}-Q[1-4]$/'],
            'compare_with' => ['nullable', Rule::in(['previous_quarter', 'same_quarter_last_year', 'custom'])],
            'custom_compare' => ['nullable', 'regex:/^\d{4}-Q[1-4]$/'],
            'timezone' => ['nullable', 'string'],
        ]);

        $timezone = $validated['timezone'] ?? config('app.timezone', 'Europe/Bucharest');
        $compareWith = $validated['compare_with'] ?? 'same_quarter_last_year';

        if ($compareWith === 'custom' && empty($validated['custom_compare'])) {
            throw ValidationException::withMessages([
                'custom_compare' => 'Custom comparison quarter is required when compare_with=custom.',
            ]);
        }

        $quarterStart = $this->resolveQuarterStart($validated['quarter'], $timezone);
        $comparisonStart = match ($compareWith) {
            'previous_quarter' => (clone $quarterStart)->subQuarter(),
            'same_quarter_last_year' => (clone $quarterStart)->subYear(),
            'custom' => $this->resolveQuarterStart($validated['custom_compare'], $timezone),
            default => (clone $quarterStart)->subYear(),
        };

        $quarterEnd = (clone $quarterStart)->addMonths(2)->endOfMonth();
        $comparisonEnd = (clone $comparisonStart)->addMonths(2)->endOfMonth();

        $currentQuarterBookings = $this->bookingsBetween($quarterStart, $quarterEnd, ['car.categories']);
        $previousQuarterBookings = $this->bookingsBetween($comparisonStart, $comparisonEnd, ['car.categories']);

        $currentRevenue = $this->sumBookingTotalsBetween($quarterStart, $quarterEnd);
        $previousRevenue = $this->sumBookingTotalsBetween($comparisonStart, $comparisonEnd);

        $currentExpenses = $this->sumExpensesBetween($quarterStart, $quarterEnd);
        $previousExpenses = $this->sumExpensesBetween($comparisonStart, $comparisonEnd);

        $currentProfit = $currentRevenue - $currentExpenses;
        $previousProfit = $previousRevenue - $previousExpenses;

        $currentMargin = $this->calculateMargin($currentRevenue, $currentExpenses);
        $previousMargin = $this->calculateMargin($previousRevenue, $previousExpenses);

        $currentFleetUtilization = $this->calculateFleetUtilization($quarterStart, $quarterEnd, $timezone);
        $previousFleetUtilization = $this->calculateFleetUtilization($comparisonStart, $comparisonEnd, $timezone);

        $quarterlyRevenueChart = $this->buildQuarterChartFromData($quarterStart, $timezone);

        $profitBySegment = $this->buildProfitBySegment(
            $quarterStart,
            $comparisonStart,
            $quarterEnd,
            $comparisonEnd
        );

        $fleetAvailability = $this->buildFleetAvailability();

        $strategicInsights = $this->buildQuarterlyInsights(
            $currentRevenue,
            $previousRevenue,
            $profitBySegment,
            $currentFleetUtilization,
            $previousFleetUtilization
        );

        $currency = $this->resolveCurrency();
        $secondaryCurrency = self::SECONDARY_CURRENCY;

        return response()->json([
            'period' => [
                'quarter' => $this->formatQuarterCode($quarterStart),
                'label' => $this->formatQuarterLabel($quarterStart),
                'comparison' => [
                    'quarter' => $this->formatQuarterCode($comparisonStart),
                    'label' => $this->formatQuarterLabel($comparisonStart),
                ],
            ],
            'kpi' => [
                'currency' => $currency,
                'currency_secondary' => $secondaryCurrency,
                'revenue' => $this->formatMonetaryComparison($currentRevenue, $previousRevenue),
                'net_profit' => $this->formatMonetaryComparison($currentProfit, $previousProfit),
                'ebitda_margin' => ['current' => $currentMargin, 'previous' => $previousMargin],
                'fleet_utilization' => ['current' => $currentFleetUtilization, 'previous' => $previousFleetUtilization],
            ],
            'quarterly_revenue' => $quarterlyRevenueChart,
            'profit_by_segment' => $profitBySegment,
            'fleet_availability' => $fleetAvailability,
            'strategic_insights' => $strategicInsights,
        ]);
    }

    public function reportsAnnual(Request $r)
    {
        $validated = $r->validate([
            'year' => ['required', 'digits:4'],
            'compare_with' => ['nullable', Rule::in(['previous_year', 'custom'])],
            'custom_compare' => ['nullable', 'digits:4'],
            'timezone' => ['nullable', 'string'],
        ]);

        $timezone = $validated['timezone'] ?? config('app.timezone', 'Europe/Bucharest');
        $compareWith = $validated['compare_with'] ?? 'previous_year';

        if ($compareWith === 'custom' && empty($validated['custom_compare'])) {
            throw ValidationException::withMessages([
                'custom_compare' => 'Custom comparison year is required when compare_with=custom.',
            ]);
        }

        $year = (int) $validated['year'];
        $yearStart = Carbon::create($year, 1, 1, 0, 0, 0, $timezone)->startOfDay();
        $yearEnd = (clone $yearStart)->endOfYear();

        $comparisonYear = $compareWith === 'custom'
            ? (int) $validated['custom_compare']
            : $year - 1;

        $comparisonStart = Carbon::create($comparisonYear, 1, 1, 0, 0, 0, $timezone)->startOfDay();
        $comparisonEnd = (clone $comparisonStart)->endOfYear();

        $currentBookings = $this->bookingsBetween($yearStart, $yearEnd, ['car.categories']);
        $previousBookings = $this->bookingsBetween($comparisonStart, $comparisonEnd, ['car.categories']);

        $currentRevenue = $this->sumBookingTotalsBetween($yearStart, $yearEnd);
        $previousRevenue = $this->sumBookingTotalsBetween($comparisonStart, $comparisonEnd);

        $currentExpenses = $this->sumExpensesBetween($yearStart, $yearEnd);
        $previousExpenses = $this->sumExpensesBetween($comparisonStart, $comparisonEnd);

        $currentProfit = $currentRevenue - $currentExpenses;
        $previousProfit = $previousRevenue - $previousExpenses;

        $currentAdrBreakdown = $this->calculateAverageDailyRateBreakdown($currentBookings);
        $currentAdr = $currentAdrBreakdown['overall'];
        $averageDailyRatePerCar = $currentAdrBreakdown['per_car'];
        $previousAdr = $this->calculateAverageDailyRate($previousBookings);
        $currentAdrRon = $this->convertEurToRon($currentAdr);
        $previousAdrRon = $this->convertEurToRon($previousAdr);

        $currentUtilization = $this->calculateFleetUtilization($yearStart, $yearEnd, $timezone);
        $previousUtilization = $this->calculateFleetUtilization($comparisonStart, $comparisonEnd, $timezone);

        $currentBookingCount = $currentBookings->count();
        $previousBookingCount = $previousBookings->count();

        $averageBookingValueCurrent = $currentBookingCount > 0
            ? round($currentRevenue / $currentBookingCount, 2)
            : 0.0;
        $averageBookingValuePrevious = $previousBookingCount > 0
            ? round($previousRevenue / $previousBookingCount, 2)
            : 0.0;

        $currentCancellations = $this->countCancelledBookingsBetween($yearStart, $yearEnd);
        $previousCancellations = $this->countCancelledBookingsBetween($comparisonStart, $comparisonEnd);

        $currentCancellationRate = $this->calculateCancellationRate($currentCancellations, $currentBookingCount);
        $previousCancellationRate = $this->calculateCancellationRate($previousCancellations, $previousBookingCount);

        $leadTimes = $this->calculateLeadTimeMetrics($currentBookings, $timezone);

        $quarterBreakdown = $this->buildAnnualQuarterBreakdown($yearStart, $comparisonStart, $timezone);

        $segmentPerformance = $this->buildAnnualSegmentPerformance(
            $yearStart,
            $yearEnd,
            $comparisonStart,
            $comparisonEnd
        );

        $cityPerformance = $this->buildAnnualCityPerformance($currentBookings, $previousBookings);

        $channelPerformance = $this->buildAnnualChannelInsights($currentBookings, $previousBookings);

        $customerRetention = $this->buildCustomerRetention($currentBookings, $yearStart);

        $revenueGrowth = $this->calculateGrowthRatio($currentRevenue, $previousRevenue);
        $profitGrowth = $this->calculateGrowthRatio($currentProfit, $previousProfit);

        $recommendations = $this->buildAnnualRecommendations(
            $revenueGrowth,
            $profitGrowth,
            $quarterBreakdown,
            $segmentPerformance,
            $customerRetention,
            $channelPerformance,
            $leadTimes
        );

        $currency = $this->resolveCurrency();
        $secondaryCurrency = self::SECONDARY_CURRENCY;

        return response()->json([
            'period' => [
                'year' => (string) $year,
                'label' => sprintf('Anul %s', $year),
                'comparison' => [
                    'year' => (string) $comparisonYear,
                    'label' => sprintf('Anul %s', $comparisonYear),
                ],
            ],
            'executive_summary' => [
                'currency' => $currency,
                'currency_secondary' => $secondaryCurrency,
                'revenue' => $this->formatMonetaryComparison($currentRevenue, $previousRevenue),
                'net_profit' => $this->formatMonetaryComparison($currentProfit, $previousProfit),
                'bookings' => ['current' => $currentBookingCount, 'previous' => $previousBookingCount],
                'average_booking_value' => $this->formatMonetaryComparison($averageBookingValueCurrent, $averageBookingValuePrevious),
                'average_daily_rate' => $this->formatMonetaryComparison($currentAdrRon, $previousAdrRon),
                'average_daily_rate_per_car' => $averageDailyRatePerCar,
                'fleet_utilization' => ['current' => $currentUtilization, 'previous' => $previousUtilization],
                'cancellation_rate' => ['current' => $currentCancellationRate, 'previous' => $previousCancellationRate],
                'lead_time_days' => $leadTimes,
            ],
            'quarter_breakdown' => $quarterBreakdown,
            'segment_performance' => $segmentPerformance,
            'city_performance' => $cityPerformance,
            'channel_performance' => $channelPerformance,
            'customer_insights' => $customerRetention,
            'operational_health' => [
                'cancellations' => [
                    'current_count' => $currentCancellations,
                    'previous_count' => $previousCancellations,
                    'current_rate' => $currentCancellationRate,
                    'previous_rate' => $previousCancellationRate,
                ],
                'average_rental_duration_days' => [
                    'current' => $this->calculateAverageDuration($currentBookings),
                    'previous' => $this->calculateAverageDuration($previousBookings),
                ],
                'fleet_utilization' => [
                    'current' => $currentUtilization,
                    'previous' => $previousUtilization,
                ],
            ],
            'strategic_recommendations' => $recommendations,
        ]);
    }

    private function countBookingsBetween(Carbon $start, Carbon $end, string $dateColumn = 'rental_start_date'): int
    {
        $startDate = $this->convertToStorageTimezone((clone $start)->startOfDay());
        $endDate = $this->convertToStorageTimezone((clone $end)->endOfDay());

        return (int) Booking::query()
            ->whereIn('status', $this->reportBookingStatuses())
            ->whereBetween($dateColumn, [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
            ->count();
    }

    private function bookingsBetween(Carbon $start, Carbon $end, array $with = []): Collection
    {
        $startDate = $this->convertToStorageTimezone((clone $start)->startOfDay());
        $endDate = $this->convertToStorageTimezone((clone $end)->endOfDay());

        $query = Booking::query()
            ->whereIn('status', $this->reportBookingStatuses())
            ->whereBetween('rental_start_date', [$startDate->toDateTimeString(), $endDate->toDateTimeString()]);

        if (! empty($with)) {
            $query->with($with);
        }

        return $query->get();
    }

    private function bookingsOverlapping(Carbon $start, Carbon $end, string $timezone, array $with = []): Collection
    {
        $startDate = $this->convertToStorageTimezone((clone $start)->startOfDay());
        $endDate = $this->convertToStorageTimezone((clone $end)->endOfDay());

        $query = Booking::query()
            ->whereIn('status', $this->reportBookingStatuses())
            ->where(function ($q) use ($startDate, $endDate) {
                $q->whereBetween('rental_start_date', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
                    ->orWhereBetween('rental_end_date', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
                    ->orWhere(function ($qq) use ($startDate, $endDate) {
                        $qq->where('rental_start_date', '<=', $startDate->toDateTimeString())
                            ->where('rental_end_date', '>=', $endDate->toDateTimeString());
                    });
            });

        if (! empty($with)) {
            $query->with($with);
        }

        return $query->get();
    }

    private function sumBookingTotalsBetween(Carbon $start, Carbon $end, ?string $direction = 'income'): float
    {
        $startDate = $this->convertToStorageTimezone((clone $start)->startOfDay());
        $endDate = $this->convertToStorageTimezone((clone $end)->endOfDay());

        $query = CarCashflow::query()
            ->whereBetween('occurred_on', [$startDate->toDateTimeString(), $endDate->toDateTimeString()]);

        if ($direction !== null) {
            $query->where(function ($q) use ($direction) {
                $q->where('direction', $direction);

                if ($direction === 'income') {
                    $q->orWhereRaw('LOWER(direction) = ?', ['in']);
                } elseif ($direction === 'expense') {
                    $q->orWhereRaw('LOWER(direction) = ?', ['out']);
                }
            });
        }

        return round((float) $query->sum('total_amount'), 2);
    }

    private function convertRonToEur(float $amountRon): float
    {
        if (abs($amountRon) < 0.005) {
            return 0.0;
        }

        return round($amountRon / self::CASHFLOW_EXCHANGE_RATE, 2);
    }

    private function convertEurToRon(float $amountEur): float
    {
        if (abs($amountEur) < 0.005) {
            return 0.0;
        }

        return round($amountEur * self::CASHFLOW_EXCHANGE_RATE, 2);
    }

    private function formatMonetaryComparison(float $currentRon, float $previousRon): array
    {
        return [
            'current' => $this->convertRonToEur($currentRon),
            'previous' => $this->convertRonToEur($previousRon),
            'current_ron' => round($currentRon, 2),
            'previous_ron' => round($previousRon, 2),
        ];
    }

    private function cashflowsBetween(
        Carbon $start,
        Carbon $end,
        ?string $direction = null,
        array $with = [],
        ?array $expenseTypes = null
    ): Collection {
        $startDate = $this->convertToStorageTimezone((clone $start)->startOfDay());
        $endDate = $this->convertToStorageTimezone((clone $end)->endOfDay());

        $query = CarCashflow::query()
            ->whereBetween('occurred_on', [$startDate->toDateTimeString(), $endDate->toDateTimeString()]);

        if ($direction !== null) {
            $query->where(function ($q) use ($direction) {
                $q->where('direction', $direction);

                if ($direction === 'income') {
                    $q->orWhereRaw('LOWER(direction) = ?', ['in']);
                } elseif ($direction === 'expense') {
                    $q->orWhereRaw('LOWER(direction) = ?', ['out']);
                }
            });
        }

        if ($expenseTypes !== null) {
            $query->where(function ($q) use ($expenseTypes) {
                $q->whereIn('expense_type', $expenseTypes);

                if (in_array('car', $expenseTypes, true)) {
                    $q->orWhereNull('expense_type');
                }
            });
        }

        if (! empty($with)) {
            $query->with($with);
        }

        return $query->get();
    }

    private function countCancelledBookingsBetween(Carbon $start, Carbon $end): int
    {
        $startDate = $this->convertToStorageTimezone((clone $start)->startOfDay());
        $endDate = $this->convertToStorageTimezone((clone $end)->endOfDay());

        return (int) Booking::query()
            ->where('status', Booking::ST_CANCELLED)
            ->whereBetween('rental_start_date', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
            ->count();
    }

    private function calculateAverageDuration(Collection $bookings): float
    {
        if ($bookings->isEmpty()) {
            return 0.0;
        }

        $totalDays = $bookings->reduce(function ($carry, Booking $booking) {
            if (! $booking->rental_start_date || ! $booking->rental_end_date) {
                return $carry;
            }

            return $carry + max(1, Carbon::parse($booking->rental_start_date)->diffInDays(Carbon::parse($booking->rental_end_date)));
        }, 0);

        return round($totalDays / max(1, $bookings->count()), 2);
    }

    private function calculateAverageDailyRate(Collection $bookings): float
    {
        return $this->calculateAverageDailyRateBreakdown($bookings)['overall'];
    }

    private function calculateAverageDailyRateBreakdown(Collection $bookings): array
    {
        $validBookings = $bookings->filter(function (Booking $booking) {
            return $this->bookingHasPricedDays($booking);
        });

        if ($validBookings->isEmpty()) {
            return [
                'overall' => 0.0,
                'per_car' => [],
            ];
        }

        $overallTotal = $validBookings->sum(fn (Booking $booking) => (float) $booking->total);
        $overallDays = $validBookings->sum(fn (Booking $booking) => $this->calculateBookingDurationDays($booking));

        $perCar = $validBookings
            ->groupBy(function (Booking $booking) {
                return $booking->car_id ?? 'unassigned';
            })
            ->map(function (Collection $carBookings) {
                $totalAmount = $carBookings->sum(fn (Booking $booking) => (float) $booking->total);
                $totalDays = $carBookings->sum(fn (Booking $booking) => $this->calculateBookingDurationDays($booking));

                if ($totalDays <= 0) {
                    return null;
                }

                /** @var Booking $first */
                $first = $carBookings->first();

                return [
                    'car_id' => $first->car_id,
                    'car_name' => $this->resolveBookingCarName($first),
                    'average_daily_rate' => round($totalAmount / $totalDays, 2),
                ];
            })
            ->filter()
            ->sortByDesc('average_daily_rate')
            ->values()
            ->all();

        if ($overallDays <= 0) {
            return [
                'overall' => 0.0,
                'per_car' => $perCar,
            ];
        }

        return [
            'overall' => round($overallTotal / $overallDays, 2),
            'per_car' => $perCar,
        ];
    }

    private function bookingHasPricedDays(Booking $booking): bool
    {
        return $booking->rental_start_date
            && $booking->rental_end_date
            && $booking->total !== null;
    }

    private function calculateBookingDurationDays(Booking $booking): int
    {
        if (! $booking->rental_start_date || ! $booking->rental_end_date) {
            return 0;
        }

        return max(1, Carbon::parse($booking->rental_start_date)->diffInDays(Carbon::parse($booking->rental_end_date)));
    }

    private function buildMonthlyCarUsageReport(Carbon $periodStart, Carbon $periodEnd, string $timezone, Collection $cars): array
    {
        if ($cars->isEmpty()) {
            return [];
        }

        $carSummaries = $cars->mapWithKeys(function (Car $car) {
            return [$car->id => [
                'car_id' => $car->id,
                'car_name' => $car->name,
                'license_plate' => $car->license_plate,
                'days_rented' => 0,
                'bookings_count' => 0,
                'total_revenue' => 0.0,
                'total_revenue_ron' => 0.0,
                'average_daily_rate' => 0.0,
                'average_daily_rate_ron' => 0.0,
            ]];
        })->all();

        $carIds = array_keys($carSummaries);
        $storageStart = $this->convertToStorageTimezone((clone $periodStart)->startOfDay());
        $storageEnd = $this->convertToStorageTimezone((clone $periodEnd)->endOfDay());

        $bookings = Booking::query()
            ->whereIn('status', $this->reportBookingStatuses())
            ->whereIn('car_id', $carIds)
            ->where(function ($q) use ($storageStart, $storageEnd) {
                $start = $storageStart->toDateTimeString();
                $end = $storageEnd->toDateTimeString();

                $q->whereBetween('rental_start_date', [$start, $end])
                    ->orWhereBetween('rental_end_date', [$start, $end])
                    ->orWhere(function ($qq) use ($start, $end) {
                        $qq->where('rental_start_date', '<=', $start)
                            ->where('rental_end_date', '>=', $end);
                    });
            })
            ->get(['id', 'car_id', 'total', 'rental_start_date', 'rental_end_date']);

        $storageTimezone = config('app.timezone', 'UTC');
        $windowStart = (clone $periodStart)->startOfDay();
        $windowEnd = (clone $periodEnd)->endOfDay();

        foreach ($bookings as $booking) {
            if (! $booking->car_id || ! isset($carSummaries[$booking->car_id])) {
                continue;
            }

            if (! $booking->rental_start_date || ! $booking->rental_end_date) {
                continue;
            }

            $bookingStart = Carbon::parse($booking->rental_start_date, $storageTimezone)->setTimezone($timezone);
            $bookingEnd = Carbon::parse($booking->rental_end_date, $storageTimezone)->setTimezone($timezone);

            $overlapStart = $bookingStart->greaterThan($windowStart) ? $bookingStart->copy() : $windowStart->copy();
            $overlapEnd = $bookingEnd->lessThan($windowEnd) ? $bookingEnd->copy() : $windowEnd->copy();

            if ($overlapStart->gte($overlapEnd)) {
                continue;
            }

            $overlapDays = max(1, $overlapStart->diffInDays($overlapEnd));
            $bookingDays = max(1, $bookingStart->diffInDays($bookingEnd));
            $allocatedAmount = $bookingDays > 0
                ? round(((float) $booking->total) * ($overlapDays / $bookingDays), 2)
                : 0.0;

            $summary = &$carSummaries[$booking->car_id];
            $summary['days_rented'] += $overlapDays;
            $summary['bookings_count'] += 1;
            $summary['total_revenue'] += $allocatedAmount;
            unset($summary);
        }

        return collect($carSummaries)->map(function (array $summary) {
            $summary['total_revenue'] = round($summary['total_revenue'], 2);
            $summary['total_revenue_ron'] = $this->convertEurToRon($summary['total_revenue']);

            if ($summary['days_rented'] > 0 && $summary['total_revenue'] > 0) {
                $summary['average_daily_rate'] = round($summary['total_revenue'] / $summary['days_rented'], 2);
            } else {
                $summary['average_daily_rate'] = 0.0;
            }

            $summary['average_daily_rate_ron'] = $this->convertEurToRon($summary['average_daily_rate']);

            return $summary;
        })->sortByDesc('total_revenue')->values()->all();
    }

    private function resolveBookingCarName(Booking $booking): string
    {
        return (string) (optional($booking->car)->name ?? $booking->car_name ?? 'Nespecificat');
    }

    private function determineBookingPeriod(Collection $bookings): ?array
    {
        if ($bookings->isEmpty()) {
            return null;
        }

        $startDates = $bookings->map(function (Booking $booking) {
            if ($booking->rental_start_date) {
                return Carbon::parse($booking->rental_start_date);
            }

            if ($booking->created_at) {
                return Carbon::parse($booking->created_at);
            }

            return null;
        })->filter();

        $endDates = $bookings->map(function (Booking $booking) {
            if ($booking->rental_end_date) {
                return Carbon::parse($booking->rental_end_date);
            }

            if ($booking->rental_start_date) {
                return Carbon::parse($booking->rental_start_date);
            }

            if ($booking->created_at) {
                return Carbon::parse($booking->created_at);
            }

            return null;
        })->filter();

        if ($startDates->isEmpty() || $endDates->isEmpty()) {
            return null;
        }

        return [$startDates->min(), $endDates->max()];
    }

    private function calculateCorporateShare(Collection $currentBookings, Collection $previousBookings): array
    {
        $currentShare = $this->ratioForBookings($currentBookings, fn (Booking $booking) => $this->isCorporateBooking($booking));
        $previousShare = $this->ratioForBookings($previousBookings, fn (Booking $booking) => $this->isCorporateBooking($booking));

        return [
            'current' => $currentShare,
            'previous' => $previousShare,
        ];
    }

    private function ratioForBookings(Collection $bookings, callable $predicate): float
    {
        if ($bookings->isEmpty()) {
            return 0.0;
        }

        $matching = $bookings->filter($predicate)->count();

        return round($matching / max(1, $bookings->count()), 4);
    }

    private function isCorporateBooking(Booking $booking): bool
    {
        if ($this->stringContainsAny($booking->coupon_code, ['corp', 'corporate', 'b2b', 'contract'])) {
            return true;
        }

        if ($this->offersContainAnyKeyword($booking->applied_offers, ['corporate', 'b2b', 'contract'])) {
            return true;
        }

        $email = strtolower((string) $booking->customer_email);
        if ($this->stringContainsAny($email, ['@corp', '@company', '@enterprise']) || Str::endsWith($email, ['.biz', '.company', '.corp'])) {
            return true;
        }

        $name = strtolower((string) $booking->customer_name);
        if ($this->stringContainsAny($name, [' srl', ' s.a.', ' llc', ' ltd', ' gmbh', 'corporate', 'group'])) {
            return true;
        }

        return false;
    }

    private function resolveCurrency(): string
    {
        return self::PRIMARY_CURRENCY;
    }

    private function buildDailyRevenueSeries(Carbon $start, Carbon $comparisonStart, string $timezone): array
    {
        $labels = ['L', 'Ma', 'Mi', 'J', 'V', 'S', 'D'];
        $series = [];

        for ($i = 0; $i < 7; $i++) {
            $currentDay = (clone $start)->addDays($i);
            $comparisonDay = (clone $comparisonStart)->addDays($i);

            $currentValue = $this->sumBookingTotalsBetween($currentDay, $currentDay);
            $previousValue = $this->sumBookingTotalsBetween($comparisonDay, $comparisonDay);

            $series[] = [
                'label' => $labels[$i] ?? $currentDay->format('D'),
                'current' => $this->convertRonToEur($currentValue),
                'previous' => $this->convertRonToEur($previousValue),
                'current_ron' => round($currentValue, 2),
                'previous_ron' => round($previousValue, 2),
            ];
        }

        return $series;
    }

    private function buildChannelMix(Collection $currentBookings, Collection $previousBookings): array
    {
        $currentCounts = $currentBookings->groupBy(fn (Booking $booking) => $this->resolveBookingChannel($booking))
            ->map->count();
        $previousCounts = $previousBookings->groupBy(fn (Booking $booking) => $this->resolveBookingChannel($booking))
            ->map->count();

        $channels = collect(['Direct', 'Corporate', 'OTA', 'Agenții'])
            ->merge($currentCounts->keys())
            ->merge($previousCounts->keys())
            ->unique()
            ->values();

        $currentTotal = max(1, $currentCounts->sum());
        $previousTotal = max(1, $previousCounts->sum());

        return $channels->map(function ($channel) use ($currentCounts, $previousCounts, $currentTotal, $previousTotal) {
            return [
                'label' => $channel,
                'current_percent' => round(($currentCounts->get($channel, 0) / $currentTotal) * 100, 2),
                'previous_percent' => round(($previousCounts->get($channel, 0) / $previousTotal) * 100, 2),
            ];
        })->values()->all();
    }

    private function resolveBookingChannel(Booking $booking): string
    {
        if ($this->isCorporateBooking($booking)) {
            return 'Corporate';
        }

        if ($this->bookingMatchesKeywords($booking, ['agency', 'agenție', 'agentie', 'agent'])) {
            return 'Agenții';
        }

        if ($this->bookingMatchesKeywords($booking, ['booking.com', 'expedia', 'trip.com', 'travelocity', 'airbnb', 'agoda', 'priceline', 'hotels.com', 'orbitz', 'kayak', 'ota'])) {
            return 'OTA';
        }

        if (! $booking->customer_id && $this->stringContainsAny($booking->customer_email, ['@booking', '@expedia', '@trip', '@agoda', '@travel'])) {
            return 'OTA';
        }

        return 'Direct';
    }

    private function bookingMatchesKeywords(Booking $booking, array $keywords): bool
    {
        if ($this->stringContainsAny($booking->coupon_code, $keywords)) {
            return true;
        }

        if ($this->stringContainsAny($booking->note, $keywords)) {
            return true;
        }

        if ($this->offersContainAnyKeyword($booking->applied_offers, $keywords)) {
            return true;
        }

        $email = strtolower((string) $booking->customer_email);
        if ($this->stringContainsAny($email, $keywords)) {
            return true;
        }

        $name = strtolower((string) $booking->customer_name);
        if ($this->stringContainsAny($name, $keywords)) {
            return true;
        }

        return false;
    }

    private function stringContainsAny(?string $value, array $needles): bool
    {
        if (! $value) {
            return false;
        }

        $haystack = Str::lower($value);

        foreach ($needles as $needle) {
            $needle = Str::lower($needle);

            if ($needle !== '' && Str::contains($haystack, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function offersContainAnyKeyword($offers, array $keywords): bool
    {
        if (empty($offers)) {
            return false;
        }

        $items = is_array($offers) ? $offers : [$offers];

        foreach ($items as $offer) {
            if (is_string($offer) && $this->stringContainsAny($offer, $keywords)) {
                return true;
            }

            if (is_array($offer)) {
                foreach ($offer as $value) {
                    if (is_string($value) && $this->stringContainsAny($value, $keywords)) {
                        return true;
                    }
                }
            }
        }

        return false;
    }

    private function calculateGrowthRatio(float $current, float $previous): float
    {
        if ($previous <= 0.0) {
            return $current > 0 ? 1.0 : 0.0;
        }

        return round(($current - $previous) / $previous, 4);
    }

    private function calculateCancellationRate(int $cancellations, int $bookings): float
    {
        $denominator = max(1, $cancellations + $bookings);

        return round($cancellations / $denominator, 4);
    }

    private function buildOccupancyBySegment(
        Carbon $currentStart,
        Carbon $currentEnd,
        Carbon $comparisonStart,
        Carbon $comparisonEnd,
        string $timezone
    ): array {
        $segmentCounts = $this->segmentCarCounts();
        if (empty($segmentCounts)) {
            return [];
        }

        $currentBookedDays = $this->calculateSegmentBookedDays($currentStart, $currentEnd, $timezone);
        $previousBookedDays = $this->calculateSegmentBookedDays($comparisonStart, $comparisonEnd, $timezone);

        $totalCurrentDays = max(1, (clone $currentStart)->startOfDay()->diffInDays((clone $currentEnd)->endOfDay()) + 1);
        $totalPreviousDays = max(1, (clone $comparisonStart)->startOfDay()->diffInDays((clone $comparisonEnd)->endOfDay()) + 1);

        $segments = collect(array_keys($segmentCounts))
            ->merge(array_keys($currentBookedDays))
            ->merge(array_keys($previousBookedDays))
            ->unique()
            ->values();

        return $segments->map(function ($segment) use ($segmentCounts, $currentBookedDays, $previousBookedDays, $totalCurrentDays, $totalPreviousDays) {
            $carCount = $segmentCounts[$segment] ?? 0;
            if ($carCount <= 0) {
                return [
                    'label' => $segment,
                    'current' => 0.0,
                    'previous' => 0.0,
                ];
            }

            $currentRatio = ($currentBookedDays[$segment] ?? 0) / ($carCount * $totalCurrentDays);
            $previousRatio = ($previousBookedDays[$segment] ?? 0) / ($carCount * $totalPreviousDays);

            return [
                'label' => $segment,
                'current' => round($currentRatio, 4),
                'previous' => round($previousRatio, 4),
            ];
        })->sortByDesc('current')->values()->all();
    }

    private function calculateSegmentBookedDays(Carbon $start, Carbon $end, string $timezone): array
    {
        return $this->bookingsOverlapping($start, $end, $timezone, ['car.categories'])
            ->reduce(function ($carry, Booking $booking) use ($start, $end, $timezone) {
                $segment = $this->resolveCarSegment($booking->car);
                $carry[$segment] = ($carry[$segment] ?? 0) + $this->calculateOccupiedDays($booking, $start, $end, $timezone);

                return $carry;
            }, []);
    }

    private function resolveCarSegment(?Car $car): string
    {
        if (! $car) {
            return 'Necunoscut';
        }

        $category = $car->primaryCategory();
        if ($category) {
            return $category->name ?? 'Necunoscut';
        }

        if ($car->name) {
            return Str::title(Str::of($car->name)->words(2, ''));
        }

        return 'Necunoscut';
    }

    private function calculateOccupiedDays(Booking $booking, Carbon $periodStart, Carbon $periodEnd, string $timezone): int
    {
        if (! $booking->rental_start_date || ! $booking->rental_end_date) {
            return 0;
        }

        $bookingStart = Carbon::parse($booking->rental_start_date)->setTimezone($timezone)->startOfDay();
        $bookingEnd = Carbon::parse($booking->rental_end_date)->setTimezone($timezone)->endOfDay();
        $rangeStart = (clone $periodStart)->setTimezone($timezone)->startOfDay();
        $rangeEnd = (clone $periodEnd)->setTimezone($timezone)->endOfDay();

        $effectiveStart = $bookingStart->greaterThan($rangeStart) ? $bookingStart : $rangeStart;
        $effectiveEnd = $bookingEnd->lessThan($rangeEnd) ? $bookingEnd : $rangeEnd;

        if ($effectiveStart->gt($effectiveEnd)) {
            return 0;
        }

        return $effectiveStart->diffInDays($effectiveEnd) + 1;
    }

    private function calculateFleetUtilization(Carbon $start, Carbon $end, string $timezone): float
    {
        $carCount = Car::count();
        if ($carCount === 0) {
            return 0.0;
        }

        $bookings = $this->bookingsOverlapping($start, $end, $timezone);
        $totalDays = max(1, (clone $start)->startOfDay()->diffInDays((clone $end)->endOfDay()) + 1);

        $occupiedDays = $bookings->reduce(function ($carry, Booking $booking) use ($start, $end, $timezone) {
            return $carry + $this->calculateOccupiedDays($booking, $start, $end, $timezone);
        }, 0);

        return round($occupiedDays / ($carCount * $totalDays), 4);
    }

    private function calculateLateReturnStats(string $timezone): array
    {
        $threshold = $this->convertToStorageTimezone(now($timezone)->subHours(4));

        $lateBookings = Booking::query()
            ->where('status', Booking::ST_RESERVED)
            ->where('rental_end_date', '<', $threshold->toDateTimeString())
            ->get(['id', 'total']);

        return [
            'count' => $lateBookings->count(),
            'value' => round((float) $lateBookings->sum(fn (Booking $booking) => (float) $booking->total), 2),
        ];
    }

    private function buildWeeklyRecommendations(
        float $currentRevenue,
        float $previousRevenue,
        int $currentBookings,
        int $previousBookings,
        array $channelMix,
        array $occupancyBySegment,
        int $cancellations,
        float $averageDuration
    ): array {
        $recommendations = [];

        $revenueGrowth = $this->calculateGrowthRatio($currentRevenue, $previousRevenue);
        $growthPercent = round($revenueGrowth * 100, 1);
        if ($revenueGrowth >= 0) {
            $recommendations[] = sprintf('Veniturile săptămânii sunt cu %s%% peste perioada de comparație. Continuă promoțiile care au adus conversii.', $growthPercent);
        } else {
            $recommendations[] = sprintf('Veniturile au scăzut cu %s%% față de săptămâna precedentă. Revizuiește campaniile active.', abs($growthPercent));
        }

        $lowestOccupancy = collect($occupancyBySegment)->sortBy('current')->first();
        if ($lowestOccupancy) {
            $recommendations[] = sprintf(
                'Segmentul %s are cea mai mică utilizare (%.1f%%). Gândește o promoție pentru a crește cererea.',
                $lowestOccupancy['label'],
                $lowestOccupancy['current'] * 100
            );
        }

        $bookingDelta = $currentBookings - $previousBookings;
        if ($bookingDelta !== 0) {
            $recommendations[] = sprintf(
                'Volumul de rezervări a %s cu %d față de perioada anterioară. Ajustează personalul din locații.',
                $bookingDelta > 0 ? 'crescut' : 'scăzut',
                abs($bookingDelta)
            );
        }

        $channelTrend = collect($channelMix)
            ->map(fn ($row) => [
                'label' => $row['label'],
                'delta' => $row['current_percent'] - $row['previous_percent'],
            ])
            ->sortByDesc('delta')
            ->first();

        if ($channelTrend && $channelTrend['delta'] > 0) {
            $recommendations[] = sprintf('Canalul %s a crescut cu %.1f pp. Redirecționează buget către acest flux.', $channelTrend['label'], $channelTrend['delta']);
        } else {
            $recommendations[] = sprintf('Rata de anulare este %.1f%% cu %d rezervări pierdute. Consolidă politicile de confirmare.', $this->calculateCancellationRate($cancellations, $currentBookings) * 100, $cancellations);
        }

        if (count($recommendations) > 3) {
            $recommendations = array_slice($recommendations, 0, 3);
        }

        if (count($recommendations) < 3) {
            $recommendations[] = sprintf('Durata medie a închirierilor este de %.1f zile. Explorează upgrade-uri pentru a crește valoarea coșului.', $averageDuration);
        }

        return $recommendations;
    }

    private function buildTopCities(Collection $currentBookings, Collection $previousBookings): array
    {
        $currentCounts = $this->countCities($currentBookings);
        $previousCounts = $this->countCities($previousBookings);

        $cities = $currentCounts->keys()->merge($previousCounts->keys())->unique()->values();

        if ($cities->isEmpty()) {
            $cities = collect(['Nespecificat']);
        }

        return $cities
            ->sortByDesc(fn ($city) => $currentCounts->get($city, 0))
            ->take(3)
            ->map(function ($city) use ($currentCounts, $previousCounts) {
                return [
                    'city' => $city,
                    'current' => $currentCounts->get($city, 0),
                    'previous' => $previousCounts->get($city, 0),
                ];
            })
            ->values()
            ->all();
    }

    private function countCities(Collection $bookings): Collection
    {
        return $bookings->map(fn (Booking $booking) => $this->extractCityFromBooking($booking))
            ->filter()
            ->groupBy(fn ($city) => $city)
            ->map->count();
    }

    private function extractCityFromBooking(Booking $booking): string
    {
        foreach (['pickup_city', 'pickup_location', 'pickup_address', 'pickup_place'] as $attribute) {
            $value = $booking->{$attribute} ?? null;
            if (! empty($value)) {
                return Str::of($value)->before(',')->trim()->title()->value();
            }
        }

        if (! empty($booking->note)) {
            if (preg_match('/(?:oras|city)\s*:\s*([A-Za-zĂÂÎȘȚăâîșț\- ]+)/iu', (string) $booking->note, $matches)) {
                return Str::of($matches[1])->trim()->title()->value();
            }
        }

        if (! empty($booking->car_name) && preg_match('/^([A-Za-zĂÂÎȘȚăâîșț\-\s]+)/u', (string) $booking->car_name, $matches)) {
            return Str::of($matches[1])->trim()->title()->value();
        }

        return 'Nespecificat';
    }

    private function buildSixMonthTrend(Carbon $month, string $timezone): array
    {
        $start = (clone $month)->subMonths(5);
        $trend = [];

        for ($i = 0; $i < 6; $i++) {
            $point = (clone $start)->addMonths($i);
            $pointEnd = (clone $point)->endOfMonth();
            $revenue = $this->sumBookingTotalsBetween($point, $pointEnd);
            $profit = $revenue - $this->sumExpensesBetween($point, $pointEnd);

            $trend[] = [
                'label' => $this->formatMonthShortLabel($point),
                'revenue' => $this->convertRonToEur($revenue),
                'revenue_ron' => round($revenue, 2),
                'profit' => $this->convertRonToEur($profit),
                'profit_ron' => round($profit, 2),
            ];
        }

        return $trend;
    }

    private function buildCustomerMix(Collection $currentBookings, Collection $previousBookings): array
    {
        return $this->buildChannelMix($currentBookings, $previousBookings);
    }

    private function buildCostStructure(Carbon $currentStart, Carbon $currentEnd, Carbon $previousStart, Carbon $previousEnd): array
    {
        $current = $this->aggregateExpensesByBucket($currentStart, $currentEnd);
        $previous = $this->aggregateExpensesByBucket($previousStart, $previousEnd);

        return [
            'fleet' => $this->formatMonetaryComparison($current['fleet'] ?? 0.0, $previous['fleet'] ?? 0.0),
            'operations' => $this->formatMonetaryComparison($current['operations'] ?? 0.0, $previous['operations'] ?? 0.0),
            'marketing' => $this->formatMonetaryComparison($current['marketing'] ?? 0.0, $previous['marketing'] ?? 0.0),
            'other' => $this->formatMonetaryComparison($current['other'] ?? 0.0, $previous['other'] ?? 0.0),
        ];
    }

    private function aggregateExpensesByBucket(Carbon $start, Carbon $end): array
    {
        $startDate = $this->convertToStorageTimezone((clone $start)->startOfDay());
        $endDate = $this->convertToStorageTimezone((clone $end)->endOfDay());

        $expenses = CarCashflow::query()
            ->select('expense_type', DB::raw('SUM(total_amount) as total'))
            ->where(function ($query) {
                $query->where('direction', 'expense')
                    ->orWhereRaw('LOWER(direction) = ?', ['out']);
            })
            ->whereBetween('occurred_on', [$startDate->toDateTimeString(), $endDate->toDateTimeString()])
            ->groupBy('expense_type')
            ->get();

        $buckets = ['fleet' => 0.0, 'operations' => 0.0, 'marketing' => 0.0, 'other' => 0.0];

        foreach ($expenses as $expense) {
            $bucket = $this->mapExpenseToBucket($expense->expense_type);
            $buckets[$bucket] = ($buckets[$bucket] ?? 0.0) + (float) $expense->total;
        }

        foreach ($buckets as $key => $value) {
            $buckets[$key] = round($value, 2);
        }

        return $buckets;
    }

    private function mapExpenseToBucket(?string $expenseType): string
    {
        $normalizedType = strtolower((string) $expenseType);

        if ($normalizedType === '') {
            return 'other';
        }

        return self::EXPENSE_TYPE_BUCKET_MAP[$normalizedType] ?? 'other';
    }

    private function sumExpensesBetween(Carbon $start, Carbon $end): float
    {
        return $this->sumBookingTotalsBetween($start, $end, 'expense');
    }

    private function buildMonthlyFocusAreas(
        float $currentRevenue,
        float $previousRevenue,
        float $currentUtilization,
        float $previousUtilization,
        array $corporateShare,
        float $currentAdr,
        float $previousAdr,
        array $topCities,
        array $costStructure,
        array $customerMix,
        string $currency,
        string $secondaryCurrency
    ): array {
        $formatMoney = function (float $value) use ($currency, $secondaryCurrency): string {
            $eurValue = $this->convertRonToEur($value);
            $eurDecimals = abs($eurValue) >= 1000 ? 0 : 2;
            $ronDecimals = abs($value) >= 1000 ? 0 : 2;

            return sprintf(
                '%s %s (%s %s)',
                number_format($eurValue, $eurDecimals, '.', ' '),
                $currency,
                number_format(round($value, 2), $ronDecimals, '.', ' '),
                $secondaryCurrency
            );
        };

        $formatDeltaMoney = static function (float $value) use ($formatMoney): string {
            if (abs($value) < 0.01) {
                return $formatMoney(0.0);
            }

            $sign = $value >= 0 ? '+' : '-';

            return $sign.' '.$formatMoney(abs($value));
        };

        $focusCandidates = [];

        $revenueDelta = $currentRevenue - $previousRevenue;
        $revenueWeight = abs($revenueDelta);
        $revenueMessage = null;
        if ($previousRevenue > 0) {
            $revenuePct = round(($revenueDelta / $previousRevenue) * 100, 1);
            if ($revenueDelta > 0) {
                $revenueMessage = sprintf(
                    'Veniturile totale au crescut cu %.1f%% față de perioada comparată (%s vs %s). Continuă campaniile cu tracțiune ridicată.',
                    $revenuePct,
                    $formatMoney($currentRevenue),
                    $formatMoney($previousRevenue)
                );
            } elseif ($revenueDelta < 0) {
                $revenueMessage = sprintf(
                    'Veniturile totale au scăzut cu %.1f%% față de perioada comparată (%s vs %s). Investighează canalele cu performanță slabă.',
                    abs($revenuePct),
                    $formatMoney($currentRevenue),
                    $formatMoney($previousRevenue)
                );
            } else {
                $revenueMessage = sprintf(
                    'Veniturile totale au rămas la același nivel, la %s. Caută inițiative pentru un nou impuls de creștere.',
                    $formatMoney($currentRevenue)
                );
            }
        } elseif ($currentRevenue > 0) {
            $revenueMessage = sprintf(
                'Veniturile totale sunt %s fără un istoric comparabil. Monitorizează evoluția pentru a stabili un baseline.',
                $formatMoney($currentRevenue)
            );
            $revenueWeight = max($revenueWeight, $currentRevenue);
        }

        if ($revenueMessage) {
            $focusCandidates[] = ['weight' => max($revenueWeight, 0.1), 'message' => $revenueMessage];
        }

        $utilDelta = round(($currentUtilization - $previousUtilization) * 100, 1);
        $utilMessage = $utilDelta > 0
            ? sprintf('Utilizarea flotei a urcat la %.1f%% (%+.1f pp). Menține rotația pe segmentele cu cerere ridicată.', $currentUtilization * 100, $utilDelta)
            : ($utilDelta < 0
                ? sprintf('Utilizarea flotei a coborât la %.1f%% (%+.1f pp). Ajustează disponibilul pe perioadele cu cerere scăzută.', $currentUtilization * 100, $utilDelta)
                : sprintf('Utilizarea flotei s-a menținut la %.1f%%. Monitorizează cererea pentru optimizări rapide.', $currentUtilization * 100));
        $focusCandidates[] = ['weight' => max(abs($utilDelta), 0.1), 'message' => $utilMessage];

        $corpDelta = round(($corporateShare['current'] - $corporateShare['previous']) * 100, 1);
        $corpCurrent = round($corporateShare['current'] * 100, 1);
        $corpMessage = $corpDelta > 0
            ? sprintf('Segmentul corporate a ajuns la %.1f%% din rezervări (%+.1f pp). Valorifică upsell-ul pe conturile strategice.', $corpCurrent, $corpDelta)
            : ($corpDelta < 0
                ? sprintf('Segmentul corporate a scăzut la %.1f%% din rezervări (%+.1f pp). Reactivează contactele majore pentru a recupera volumele.', $corpCurrent, $corpDelta)
                : sprintf('Segmentul corporate se menține la %.1f%% din rezervări. Continuă relațiile cu conturile cheie.', $corpCurrent));
        $focusCandidates[] = ['weight' => max(abs($corpDelta), 0.1), 'message' => $corpMessage];

        $adrDelta = round($currentAdr - $previousAdr, 2);
        $adrMessage = $adrDelta > 0
            ? sprintf('Tariful mediu zilnic este %.2f (%+.2f). Extinde pachetele premium pentru a profita de trend.', $currentAdr, $adrDelta)
            : ($adrDelta < 0
                ? sprintf('Tariful mediu zilnic este %.2f (%+.2f). Revizuiește discount-urile și politicile promoționale.', $currentAdr, $adrDelta)
                : sprintf('Tariful mediu zilnic s-a menținut la %.2f. Monitorizează elasticitatea la preț în următoarea perioadă.', $currentAdr));
        $focusCandidates[] = ['weight' => max(abs($adrDelta), 0.1), 'message' => $adrMessage];

        $cityShift = $this->resolveLargestCityShift($topCities);
        if ($cityShift !== null) {
            $focusCandidates[] = $cityShift;
        }

        $costShift = $this->resolveDominantCostShift($costStructure, $formatMoney, $formatDeltaMoney);
        if ($costShift !== null) {
            $focusCandidates[] = $costShift;
        }

        $channelShift = $this->resolveLargestChannelShift($customerMix);
        if ($channelShift !== null) {
            $focusCandidates[] = $channelShift;
        }

        usort($focusCandidates, static fn ($a, $b) => $b['weight'] <=> $a['weight']);

        return array_values(array_map(static fn ($candidate) => $candidate['message'], array_slice($focusCandidates, 0, 3)));
    }

    private function resolveLargestCityShift(array $topCities): ?array
    {
        $largest = null;

        foreach ($topCities as $cityData) {
            $current = (float) ($cityData['current'] ?? 0);
            $previous = (float) ($cityData['previous'] ?? 0);
            $delta = $current - $previous;
            $absDelta = abs($delta);

            if ($largest === null || $absDelta > $largest['weight']) {
                $pct = $previous > 0 ? round(($delta / $previous) * 100, 1) : null;
                $formattedDelta = $pct !== null
                    ? sprintf('%+.1f%%', $pct)
                    : sprintf('%+d', (int) round($delta));
                $largest = [
                    'weight' => $absDelta,
                    'message' => $delta > 0
                        ? sprintf(
                            'Cererea din %s a crescut la %.0f rezervări (%s). Pregătește suplimentarea flotei locale.',
                            $cityData['city'] ?? 'Nespecificat',
                            $current,
                            $formattedDelta
                        )
                        : ($delta < 0
                            ? sprintf(
                                'Rezervările din %s au scăzut la %.0f (%s). Planifică acțiuni comerciale pentru a recâștiga cererea.',
                                $cityData['city'] ?? 'Nespecificat',
                                $current,
                                $formattedDelta
                            )
                            : sprintf(
                                'Rezervările din %s se mențin la %.0f. Consolidează parteneriatele locale pentru creștere.',
                                $cityData['city'] ?? 'Nespecificat',
                                $current
                            )),
                ];
            }
        }

        return $largest;
    }

    private function resolveDominantCostShift(array $costStructure, callable $formatMoney, callable $formatDeltaMoney): ?array
    {
        $labels = [
            'fleet' => 'flotă',
            'operations' => 'operaționale',
            'marketing' => 'marketing',
            'other' => 'diverse',
        ];

        $largest = null;

        foreach ($costStructure as $bucket => $values) {
            $current = (float) ($values['current'] ?? 0.0);
            $previous = (float) ($values['previous'] ?? 0.0);
            $delta = $current - $previous;
            $absDelta = abs($delta);

            if ($largest === null || $absDelta > $largest['weight']) {
                $label = $labels[$bucket] ?? $bucket;
                $message = $delta > 0
                    ? sprintf(
                        'Cheltuielile %s au crescut la %s (%s față de perioada comparată). Revizuiește bugetele pentru a controla marjele.',
                        $label,
                        $formatMoney($current),
                        $formatDeltaMoney($delta)
                    )
                    : ($delta < 0
                        ? sprintf(
                            'Cheltuielile %s au scăzut la %s (%s față de perioada comparată). Evaluează impactul asupra operațiunilor.',
                            $label,
                            $formatMoney($current),
                            $formatDeltaMoney($delta)
                        )
                        : sprintf(
                            'Cheltuielile %s s-au menținut la %s. Caută optimizări țintite pentru a îmbunătăți marjele.',
                            $label,
                            $formatMoney($current)
                        ));

                $largest = [
                    'weight' => $absDelta,
                    'message' => $message,
                ];
            }
        }

        return $largest;
    }

    private function resolveLargestChannelShift(array $customerMix): ?array
    {
        $largest = null;

        foreach ($customerMix as $entry) {
            $current = (float) ($entry['current_percent'] ?? 0.0);
            $previous = (float) ($entry['previous_percent'] ?? 0.0);
            $delta = $current - $previous;
            $absDelta = abs($delta);

            if ($largest === null || $absDelta > $largest['weight']) {
                $message = $delta > 0
                    ? sprintf(
                        '%s reprezintă acum %.1f%% din mix (%+.1f pp). Menține inițiativele care susțin canalul.',
                        $entry['label'] ?? 'Canal',
                        $current,
                        $delta
                    )
                    : ($delta < 0
                        ? sprintf(
                            '%s a coborât la %.1f%% din mix (%+.1f pp). Planifică acțiuni pentru a inversa trendul.',
                            $entry['label'] ?? 'Canal',
                            $current,
                            $delta
                        )
                        : sprintf(
                            '%s se menține la %.1f%% din mix. Continuă campaniile dedicate canalului.',
                            $entry['label'] ?? 'Canal',
                            $current
                        ));

                $largest = [
                    'weight' => $absDelta,
                    'message' => $message,
                ];
            }
        }

        return $largest;
    }

    private function buildQuarterChartFromData(Carbon $quarterStart, string $timezone): array
    {
        $chart = [];

        for ($i = 0; $i < 3; $i++) {
            $month = (clone $quarterStart)->addMonths($i);
            $monthEnd = (clone $month)->endOfMonth();
            $current = $this->sumBookingTotalsBetween($month, $monthEnd);
            $previousMonth = (clone $month)->subYear();
            $previousMonthEnd = (clone $previousMonth)->endOfMonth();
            $previous = $this->sumBookingTotalsBetween($previousMonth, $previousMonthEnd);

            $chart[] = [
                'label' => self::MONTH_NAMES[(int) $month->format('n')] ?? $month->format('F'),
                'current' => $this->convertRonToEur($current),
                'previous' => $this->convertRonToEur($previous),
                'current_ron' => round($current, 2),
                'previous_ron' => round($previous, 2),
            ];
        }

        return $chart;
    }

    private function buildProfitBySegment(
        Carbon $currentStart,
        Carbon $previousStart,
        Carbon $currentEnd,
        Carbon $previousEnd
    ): array {
        $currentRevenue = $this->calculateRevenueBySegment($currentStart, $currentEnd);
        $previousRevenue = $this->calculateRevenueBySegment($previousStart, $previousEnd);

        $currentExpenses = $this->calculateExpensesBySegment($currentStart, $currentEnd);
        $previousExpenses = $this->calculateExpensesBySegment($previousStart, $previousEnd);

        $segments = collect(array_keys($currentRevenue + $previousRevenue + $currentExpenses + $previousExpenses))
            ->unique()
            ->values();

        return $segments->map(function ($segment) use ($currentRevenue, $previousRevenue, $currentExpenses, $previousExpenses) {
            $current = ($currentRevenue[$segment] ?? 0.0) - ($currentExpenses[$segment] ?? 0.0);
            $previous = ($previousRevenue[$segment] ?? 0.0) - ($previousExpenses[$segment] ?? 0.0);

            return [
                'segment' => $segment,
                'current' => $this->convertRonToEur($current),
                'previous' => $this->convertRonToEur($previous),
                'current_ron' => round($current, 2),
                'previous_ron' => round($previous, 2),
            ];
        })->sortByDesc('current')->values()->all();
    }

    private function calculateRevenueBySegment(Carbon $start, Carbon $end): array
    {
        $cashflows = $this->cashflowsBetween($start, $end, 'income', ['car.categories']);

        return $cashflows->reduce(function ($carry, CarCashflow $cashflow) {
            $segment = $this->resolveCarSegment($cashflow->car);
            $carry[$segment] = ($carry[$segment] ?? 0.0) + (float) $cashflow->total_amount;

            return $carry;
        }, []);
    }

    private function calculateExpensesBySegment(Carbon $start, Carbon $end): array
    {
        $cashflows = $this->cashflowsBetween($start, $end, 'expense', ['car.categories'], ['car']);

        return $cashflows->reduce(function ($carry, CarCashflow $cashflow) {
            $segment = $this->resolveCarSegment($cashflow->car);
            $carry[$segment] = ($carry[$segment] ?? 0.0) + (float) $cashflow->total_amount;

            return $carry;
        }, []);
    }

    private function buildFleetAvailability(): array
    {
        $statusCounts = Car::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->get();

        $total = max(1, $statusCounts->sum('total'));

        $mapped = $statusCounts->reduce(function ($carry, $row) {
            $label = $this->mapCarStatusToLabel($row->status);
            $carry[$label] = ($carry[$label] ?? 0) + (int) $row->total;

            return $carry;
        }, []);

        $labels = collect(['Activ', 'Service', 'Vânzare', 'Rezervă'])
            ->merge(array_keys($mapped))
            ->unique();

        return $labels->map(function ($label) use ($mapped, $total) {
            $percentage = round((($mapped[$label] ?? 0) / $total) * 100, 2);

            return [
                'label' => $label,
                'current_percent' => $percentage,
                'previous_percent' => $percentage,
            ];
        })->values()->all();
    }

    private function mapCarStatusToLabel(?string $status): string
    {
        $status = strtolower((string) $status);

        return match (true) {
            $status === 'available' || $status === 'active' => 'Activ',
            Str::contains($status, ['service', 'repair', 'maintenance']) => 'Service',
            Str::contains($status, ['sale', 'sell', 'vanzare']) => 'Vânzare',
            Str::contains($status, ['reserve', 'hold']) => 'Rezervă',
            default => Str::title($status ?: 'Altele'),
        };
    }

    private function buildQuarterlyInsights(
        float $currentRevenue,
        float $previousRevenue,
        array $profitBySegment,
        float $currentUtilization,
        float $previousUtilization
    ): array {
        $insights = [];

        $growth = $this->calculateGrowthRatio($currentRevenue, $previousRevenue);
        $insights[] = sprintf(
            'Veniturile trimestriale sunt %s cu %.1f%% față de perioada comparată.',
            $growth >= 0 ? 'mai mari' : 'mai mici',
            abs($growth) * 100
        );

        $topSegment = collect($profitBySegment)->sortByDesc('current')->first();
        if ($topSegment) {
            $segmentGrowth = $this->calculateGrowthRatio($topSegment['current'], $topSegment['previous']);
            $insights[] = sprintf(
                'Segmentul %s generează %.2f %s (%.2f %s) profit și evoluează cu %.1f%% vs comparație.',
                $topSegment['segment'],
                $topSegment['current'],
                self::PRIMARY_CURRENCY,
                $topSegment['current_ron'] ?? 0.0,
                self::SECONDARY_CURRENCY,
                $segmentGrowth * 100
            );
        }

        $utilDelta = round(($currentUtilization - $previousUtilization) * 100, 1);
        $insights[] = sprintf(
            'Utilizarea flotei s-a schimbat cu %s pp. Ajustează planul de mentenanță pentru a optimiza disponibilitatea.',
            $utilDelta
        );

        return $insights;
    }

    private function calculateLeadTimeMetrics(Collection $bookings, string $timezone): array
    {
        $leadTimes = $bookings
            ->map(function (Booking $booking) use ($timezone) {
                if (! $booking->created_at || ! $booking->rental_start_date) {
                    return null;
                }

                $created = Carbon::parse($booking->created_at)->setTimezone($timezone);
                $start = Carbon::parse($booking->rental_start_date)->setTimezone($timezone);

                if ($start->lessThanOrEqualTo($created)) {
                    return 0.0;
                }

                $minutes = $created->diffInMinutes($start);

                return round($minutes / 1440, 2);
            })
            ->filter(fn ($value) => $value !== null)
            ->sort()
            ->values();

        if ($leadTimes->isEmpty()) {
            return [
                'average' => 0.0,
                'median' => 0.0,
                'p90' => 0.0,
            ];
        }

        $count = $leadTimes->count();
        $average = round($leadTimes->avg(), 2);
        $mid = intdiv($count, 2);
        $median = $count % 2 === 1
            ? $leadTimes->get($mid)
            : round(($leadTimes->get($mid - 1) + $leadTimes->get($mid)) / 2, 2);
        $p90Index = max(0, (int) ceil($count * 0.9) - 1);
        $p90 = $leadTimes->get($p90Index);

        return [
            'average' => $average,
            'median' => $median,
            'p90' => $p90,
        ];
    }

    private function buildAnnualQuarterBreakdown(Carbon $yearStart, Carbon $comparisonStart, string $timezone): array
    {
        $data = [];

        for ($i = 0; $i < 4; $i++) {
            $quarterStart = (clone $yearStart)->addMonths($i * 3);
            $quarterEnd = (clone $quarterStart)->addMonths(2)->endOfMonth();

            $comparisonQuarterStart = (clone $comparisonStart)->addMonths($i * 3);
            $comparisonQuarterEnd = (clone $comparisonQuarterStart)->addMonths(2)->endOfMonth();

            $currentBookings = $this->bookingsBetween($quarterStart, $quarterEnd, ['car.categories']);
            $previousBookings = $this->bookingsBetween($comparisonQuarterStart, $comparisonQuarterEnd, ['car.categories']);

            $currentRevenue = $this->sumBookingTotalsBetween($quarterStart, $quarterEnd);
            $previousRevenue = $this->sumBookingTotalsBetween($comparisonQuarterStart, $comparisonQuarterEnd);

            $currentExpenses = $this->sumExpensesBetween($quarterStart, $quarterEnd);
            $previousExpenses = $this->sumExpensesBetween($comparisonQuarterStart, $comparisonQuarterEnd);

            $currentProfit = $currentRevenue - $currentExpenses;
            $previousProfit = $previousRevenue - $previousExpenses;
            $currentAdrBreakdown = $this->calculateAverageDailyRateBreakdown($currentBookings);
            $currentAdr = $currentAdrBreakdown['overall'];
            $currentAdrPerCar = $currentAdrBreakdown['per_car'];
            $previousAdr = $this->calculateAverageDailyRate($previousBookings);
            $currentAdrRon = $this->convertEurToRon($currentAdr);
            $previousAdrRon = $this->convertEurToRon($previousAdr);

            $data[] = [
                'quarter' => $this->formatQuarterCode($quarterStart),
                'label' => $this->formatQuarterLabel($quarterStart),
                'revenue' => array_merge(
                    $this->formatMonetaryComparison($currentRevenue, $previousRevenue),
                    ['growth_ratio' => $this->calculateGrowthRatio($currentRevenue, $previousRevenue)]
                ),
                'net_profit' => array_merge(
                    $this->formatMonetaryComparison($currentProfit, $previousProfit),
                    ['growth_ratio' => $this->calculateGrowthRatio($currentProfit, $previousProfit)]
                ),
                'bookings' => [
                    'current' => $currentBookings->count(),
                    'previous' => $previousBookings->count(),
                    'growth_ratio' => $this->calculateGrowthRatio(
                        (float) $currentBookings->count(),
                        (float) $previousBookings->count()
                    ),
                ],
                'fleet_utilization' => $this->calculateFleetUtilization($quarterStart, $quarterEnd, $timezone),
                'average_daily_rate' => $this->formatMonetaryComparison($currentAdrRon, $previousAdrRon),
                'average_daily_rate_per_car' => $currentAdrPerCar,
            ];
        }

        return $data;
    }

    private function buildAnnualSegmentPerformance(
        Carbon $currentStart,
        Carbon $currentEnd,
        Carbon $comparisonStart,
        Carbon $comparisonEnd
    ): array {
        $currentRevenue = $this->calculateRevenueBySegment($currentStart, $currentEnd);
        $previousRevenue = $this->calculateRevenueBySegment($comparisonStart, $comparisonEnd);

        $currentExpenses = $this->calculateExpensesBySegment($currentStart, $currentEnd);
        $previousExpenses = $this->calculateExpensesBySegment($comparisonStart, $comparisonEnd);

        $segments = collect(array_keys($currentRevenue))
            ->merge(array_keys($previousRevenue))
            ->merge(array_keys($currentExpenses))
            ->merge(array_keys($previousExpenses))
            ->unique()
            ->values();

        $totalRevenue = array_sum(array_map('floatval', $currentRevenue));

        $segmentRows = $segments->map(function ($segment) use (
            $currentRevenue,
            $previousRevenue,
            $currentExpenses,
            $previousExpenses,
            $totalRevenue
        ) {
            $currentRevenueValue = (float) ($currentRevenue[$segment] ?? 0.0);
            $previousRevenueValue = (float) ($previousRevenue[$segment] ?? 0.0);
            $currentExpenseValue = (float) ($currentExpenses[$segment] ?? 0.0);
            $previousExpenseValue = (float) ($previousExpenses[$segment] ?? 0.0);

            $currentProfitValue = $currentRevenueValue - $currentExpenseValue;
            $previousProfitValue = $previousRevenueValue - $previousExpenseValue;

            $share = $totalRevenue > 0 ? round($currentRevenueValue / $totalRevenue, 4) : 0.0;

            $revenue = $this->formatMonetaryComparison($currentRevenueValue, $previousRevenueValue);
            $netProfit = $this->formatMonetaryComparison($currentProfitValue, $previousProfitValue);
            $netProfit['growth_ratio'] = $this->calculateGrowthRatio($currentProfitValue, $previousProfitValue);

            return [
                'segment' => $segment,
                'revenue' => $revenue,
                'net_profit' => $netProfit,
                'share' => $share,
            ];
        })->sortByDesc(fn ($row) => $row['revenue']['current'])->values();

        $totalRevenueRon = (float) array_sum(array_map('floatval', $currentRevenue));
        $totalProfitRon = $segmentRows->sum(fn ($row) => $row['net_profit']['current_ron'] ?? 0.0);
        $totalProfit = round($segmentRows->sum(fn ($row) => $row['net_profit']['current']), 2);

        return [
            'segments' => $segmentRows->values()->all(),
            'totals' => [
                'revenue' => $this->convertRonToEur($totalRevenueRon),
                'revenue_ron' => round($totalRevenueRon, 2),
                'net_profit' => $totalProfit,
                'net_profit_ron' => round($totalProfitRon, 2),
            ],
        ];
    }

    private function buildAnnualCityPerformance(Collection $currentBookings, Collection $previousBookings): array
    {
        $currentCounts = $this->countCities($currentBookings);
        $previousCounts = $this->countCities($previousBookings);

        $topCities = $currentCounts
            ->sortDesc()
            ->take(5)
            ->map(function ($count, $city) use ($previousCounts) {
                $previous = (int) $previousCounts->get($city, 0);

                return [
                    'city' => $city,
                    'current' => (int) $count,
                    'previous' => $previous,
                    'growth_ratio' => $this->calculateGrowthRatio((float) $count, (float) $previous),
                ];
            })
            ->values()
            ->all();

        $growthCandidates = $currentCounts
            ->keys()
            ->merge($previousCounts->keys())
            ->unique()
            ->map(function ($city) use ($currentCounts, $previousCounts) {
                $current = (int) $currentCounts->get($city, 0);
                $previous = (int) $previousCounts->get($city, 0);

                return [
                    'city' => $city,
                    'current' => $current,
                    'previous' => $previous,
                    'growth_ratio' => $this->calculateGrowthRatio((float) $current, (float) $previous),
                ];
            });

        $growthLeaders = $growthCandidates
            ->filter(fn ($row) => $row['current'] > 0)
            ->sortByDesc(fn ($row) => $row['growth_ratio'])
            ->take(5)
            ->values()
            ->all();

        return [
            'top_cities' => $topCities,
            'growth_leaders' => $growthLeaders,
        ];
    }

    private function buildAnnualChannelInsights(Collection $currentBookings, Collection $previousBookings): array
    {
        $mix = $this->buildChannelMix($currentBookings, $previousBookings);

        $trend = collect($mix)
            ->map(function ($row) {
                return [
                    'label' => $row['label'],
                    'delta_percent' => round($row['current_percent'] - $row['previous_percent'], 2),
                ];
            })
            ->sortByDesc(fn ($row) => $row['delta_percent'])
            ->values()
            ->all();

        $dominant = collect($mix)
            ->sortByDesc(fn ($row) => $row['current_percent'])
            ->first();

        return [
            'mix' => $mix,
            'year_over_year' => $trend,
            'dominant_channel' => $dominant ? [
                'label' => $dominant['label'],
                'current_percent' => $dominant['current_percent'],
                'delta_percent' => round($dominant['current_percent'] - $dominant['previous_percent'], 2),
            ] : null,
        ];
    }

    private function buildCustomerRetention(Collection $currentBookings, Carbon $periodStart): array
    {
        $customerIds = $currentBookings->pluck('customer_id')->filter()->unique();

        if ($customerIds->isEmpty()) {
            return [
                'new_customers' => ['unique' => 0, 'bookings' => 0, 'revenue' => 0.0],
                'repeat_customers' => ['unique' => 0, 'bookings' => 0, 'revenue' => 0.0],
                'repeat_ratio' => 0.0,
                'repeat_revenue_share' => 0.0,
                'average_repeat_booking_value' => 0.0,
            ];
        }

        $storageStart = $this->convertToStorageTimezone((clone $periodStart)->startOfDay());

        $previousCustomerIds = Booking::query()
            ->whereIn('customer_id', $customerIds)
            ->where('rental_start_date', '<', $storageStart->toDateTimeString())
            ->whereIn('status', $this->reportBookingStatuses())
            ->pluck('customer_id')
            ->unique();

        $repeatBookings = $currentBookings->filter(function (Booking $booking) use ($previousCustomerIds) {
            return $booking->customer_id && $previousCustomerIds->contains($booking->customer_id);
        });

        $repeatCustomers = $repeatBookings->pluck('customer_id')->unique();
        $newCustomers = $customerIds->diff($previousCustomerIds);

        $repeatRevenue = $repeatBookings->sum(fn (Booking $booking) => (float) $booking->total);
        $totalRevenue = $currentBookings->sum(fn (Booking $booking) => (float) $booking->total);
        $newRevenue = $totalRevenue - $repeatRevenue;

        $repeatRatio = $customerIds->count() > 0
            ? round($repeatCustomers->count() / $customerIds->count(), 4)
            : 0.0;

        $repeatRevenueShare = $totalRevenue > 0
            ? round($repeatRevenue / $totalRevenue, 4)
            : 0.0;

        $averageRepeatValue = $repeatBookings->count() > 0
            ? round($repeatRevenue / $repeatBookings->count(), 2)
            : 0.0;

        return [
            'new_customers' => [
                'unique' => $newCustomers->count(),
                'bookings' => $currentBookings->whereIn('customer_id', $newCustomers)->count(),
                'revenue' => round($newRevenue, 2),
            ],
            'repeat_customers' => [
                'unique' => $repeatCustomers->count(),
                'bookings' => $repeatBookings->count(),
                'revenue' => round($repeatRevenue, 2),
            ],
            'repeat_ratio' => $repeatRatio,
            'repeat_revenue_share' => $repeatRevenueShare,
            'average_repeat_booking_value' => $averageRepeatValue,
        ];
    }

    private function buildAnnualRecommendations(
        float $revenueGrowth,
        float $profitGrowth,
        array $quarterBreakdown,
        array $segmentPerformance,
        array $customerRetention,
        array $channelPerformance,
        array $leadTimeMetrics
    ): array {
        $recommendations = [];

        $revenuePercent = round($revenueGrowth * 100, 1);
        if ($revenueGrowth >= 0) {
            $recommendations[] = sprintf(
                'Veniturile anuale au crescut cu %s%% față de anul de comparație. Continuă politicile tarifare și campaniile care au generat rezultatele.',
                $revenuePercent
            );
        } else {
            $recommendations[] = sprintf(
                'Veniturile anuale au scăzut cu %s%%. Reevaluează campaniile promoționale și calibrările de preț în segmentele cheie.',
                abs($revenuePercent)
            );
        }

        $profitPercent = round($profitGrowth * 100, 1);
        if ($profitGrowth >= 0) {
            $recommendations[] = sprintf(
                'Profitul net este cu %s%% mai mare YoY. Direcționează buget suplimentar către canalele cu marjă ridicată pentru a menține trendul.',
                $profitPercent
            );
        } else {
            $recommendations[] = sprintf(
                'Profitul net a scăzut cu %s%% YoY. Prioritizează optimizările de cost în flota cu rotație redusă.',
                abs($profitPercent)
            );
        }

        $worstQuarter = collect($quarterBreakdown)
            ->sortBy(fn ($quarter) => $quarter['revenue']['growth_ratio'])
            ->first();

        if ($worstQuarter) {
            $recommendations[] = sprintf(
                'Trimestrul %s a avut cea mai slabă evoluție a veniturilor (%.1f%%). Planifică acțiuni comerciale dedicate pentru a recupera decalajul.',
                $worstQuarter['quarter'],
                $worstQuarter['revenue']['growth_ratio'] * 100
            );
        }

        $topSegment = collect($segmentPerformance['segments'] ?? [])->first();
        if ($topSegment) {
            $recommendations[] = sprintf(
                'Segmentul %s generează %.1f%% din venituri și %.2f %s (%.2f %s) profit. Dezvoltă pachete dedicate pentru a consolida poziția.',
                $topSegment['segment'],
                $topSegment['share'] * 100,
                $topSegment['net_profit']['current'],
                self::PRIMARY_CURRENCY,
                $topSegment['net_profit']['current_ron'] ?? 0.0,
                self::SECONDARY_CURRENCY
            );
        }

        $dominantChannel = $channelPerformance['dominant_channel'] ?? null;
        if ($dominantChannel) {
            if (($dominantChannel['delta_percent'] ?? 0.0) >= 0) {
                $recommendations[] = sprintf(
                    'Canalul %s a ajuns la %.1f%% din rezervări, în creștere cu %.1f pp. Scalează investițiile media în acest flux.',
                    $dominantChannel['label'],
                    $dominantChannel['current_percent'],
                    $dominantChannel['delta_percent']
                );
            } else {
                $recommendations[] = sprintf(
                    'Canalul %s și-a redus ponderea la %.1f%% (%.1f pp). Analizează motivele și ajustează mix-ul.',
                    $dominantChannel['label'],
                    $dominantChannel['current_percent'],
                    $dominantChannel['delta_percent']
                );
            }
        }

        $repeatRatio = $customerRetention['repeat_ratio'] ?? 0.0;
        $recommendations[] = sprintf(
            'Rata de retenție a clienților este %.1f%%. Introdu beneficii suplimentare pentru a crește fidelizarea peste 45%%.',
            $repeatRatio * 100
        );

        $averageLead = $leadTimeMetrics['average'] ?? 0.0;
        if ($averageLead < 5) {
            $recommendations[] = sprintf(
                'Lead time-ul mediu este %.1f zile – lansează campanii early booking pentru a asigura vizibilitate anticipată.',
                $averageLead
            );
        } else {
            $recommendations[] = sprintf(
                'Lead time-ul mediu este %.1f zile, oferind spațiu pentru cross-sell înainte de ridicare. Automatizează reminderele premium.',
                $averageLead
            );
        }

        return array_slice(array_unique($recommendations), 0, 6);
    }

    private function calculateMargin(float $revenue, float $expenses): float
    {
        if ($revenue <= 0.0) {
            return 0.0;
        }

        return round(($revenue - $expenses) / $revenue, 4);
    }

    private function segmentCarCounts(): array
    {
        return Car::with('categories')->get()->reduce(function ($carry, Car $car) {
            $segment = $this->resolveCarSegment($car);
            $carry[$segment] = ($carry[$segment] ?? 0) + 1;

            return $carry;
        }, []);
    }

    private function reportBookingStatuses(): array
    {
        return [Booking::ST_RESERVED, Booking::ST_COMPLETED];
    }

    private function convertToStorageTimezone(Carbon $date): Carbon
    {
        $storageTimezone = config('app.timezone', 'UTC');

        return $date->clone()->setTimezone($storageTimezone);
    }

    private function formatMonthLabel(Carbon $date): string
    {
        $month = (int) $date->format('n');

        return sprintf('%s %s', self::MONTH_NAMES[$month] ?? $date->format('F'), $date->format('Y'));
    }

    private function formatMonthShortLabel(Carbon $date): string
    {
        $month = (int) $date->format('n');

        return sprintf('%s %s', self::MONTH_SHORT_NAMES[$month] ?? $date->format('M'), $date->format('Y'));
    }

    private function resolveQuarterStart(string $code, string $timezone): Carbon
    {
        if (! preg_match('/^(\d{4})-Q([1-4])$/', $code, $matches)) {
            throw ValidationException::withMessages([
                'quarter' => 'Invalid quarter format. Expected YYYY-Q{1|2|3|4}.',
            ]);
        }

        [$year, $quarter] = [(int) $matches[1], (int) $matches[2]];
        $month = (($quarter - 1) * 3) + 1;

        return Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfDay();
    }

    private function formatQuarterCode(Carbon $date): string
    {
        $quarter = (int) ceil($date->format('n') / 3);

        return sprintf('%s-Q%s', $date->format('Y'), $quarter);
    }

    private function formatQuarterLabel(Carbon $date): string
    {
        $quarter = (int) ceil($date->format('n') / 3);

        return sprintf('Trimestrul %s %s', self::QUARTER_ROMAN[$quarter] ?? $quarter, $date->format('Y'));
    }
}
