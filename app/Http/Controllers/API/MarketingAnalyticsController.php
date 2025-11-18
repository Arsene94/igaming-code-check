<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\TrafficSource;
use App\Support\Marketing\AttributionResolver;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MarketingAnalyticsController extends Controller
{
    public function overview(Request $request): JsonResponse
    {
        [$rangeStart, $rangeEnd] = $this->resolveDateRange($request);

        $bookings = $this->bookingQuery($rangeStart, $rangeEnd)
            ->select('id', 'customer_id', 'customer_email', 'total')
            ->get();

        $summaries = AttributionResolver::summarizeCustomers($bookings);

        $totalCustomers = Customer::query()->count();
        $returningCustomers = $summaries->filter(fn (array $row) => $row['bookings'] > 1)->count();
        $averageLtv = $summaries->isNotEmpty()
            ? round((float) $summaries->avg(fn (array $row) => $row['revenue']), 2)
            : 0.0;
        $retentionRate = $totalCustomers > 0
            ? round(($returningCustomers / $totalCustomers) * 100, 2)
            : 0.0;

        $averageRating = $this->computeAverageRating($rangeStart, $rangeEnd);

        return response()->json([
            'total_customers' => $totalCustomers,
            'retention_rate' => $retentionRate,
            'average_LTV' => $averageLtv,
            'average_rating' => $averageRating,
        ]);
    }

    public function sources(Request $request): JsonResponse
    {
        [$rangeStart, $rangeEnd] = $this->resolveDateRange($request);

        $stats = $this->bookingQuery($rangeStart, $rangeEnd)
            ->leftJoin('dacars_traffic_sources as ts', 'ts.id', '=', 'dacars_bookings.traffic_source_id')
            ->selectRaw("COALESCE(NULLIF(TRIM(ts.channel), ''), 'direct') as channel")
            ->selectRaw('COUNT(*) as bookings')
            ->selectRaw('AVG(total) as avg_revenue')
            ->selectRaw('SUM(total) as total_revenue')
            ->groupBy('channel')
            ->orderByDesc('total_revenue')
            ->get();

        $campaigns = $this->campaignStats($rangeStart, $rangeEnd);

        $channels = $stats->map(function ($row) use ($campaigns) {
            $channel = (string) $row->channel;
            $bookings = (int) $row->bookings;
            $avgRevenue = $row->avg_revenue !== null ? (float) $row->avg_revenue : 0.0;
            $totalRevenue = $row->total_revenue !== null ? (float) $row->total_revenue : 0.0;
            $campaign = $campaigns->get($channel, ['cost' => 0.0, 'leads' => 0, 'conversions' => null]);

            $cost = (float) ($campaign['cost'] ?? 0.0);
            $leads = (int) ($campaign['leads'] ?? 0);
            $conversions = $campaign['conversions'] !== null
                ? (int) $campaign['conversions']
                : $bookings;

            $cpaBase = $conversions > 0 ? $conversions : $bookings;
            $cpa = $cpaBase > 0 ? round($cost / $cpaBase, 2) : 0.0;
            $conversion = $leads > 0 ? round(($conversions / $leads) * 100, 2) : 0.0;

            return [
                'channel' => $channel,
                'bookings' => $bookings,
                'avg_revenue' => round($avgRevenue, 2),
                'total_revenue' => round($totalRevenue, 2),
                'CPA' => $cpa,
                'conversion_rate' => $conversion,
            ];
        })->sortByDesc('total_revenue')->take(10)->values();

        return response()->json([
            'top_channels' => $channels,
        ]);
    }

    public function retention(Request $request): JsonResponse
    {
        [$rangeStart, $rangeEnd] = $this->resolveDateRange($request);

        $bookings = $this->bookingQuery($rangeStart, $rangeEnd)
            ->select('id', 'customer_id', 'customer_email', 'total', 'created_at')
            ->orderBy('created_at')
            ->get();

        $summaries = AttributionResolver::summarizeCustomers($bookings);
        $totalTrackedCustomers = $summaries->count();
        $returningCustomers = $summaries->filter(fn (array $row) => $row['bookings'] > 1);
        $returningCount = $returningCustomers->count();
        $singleCount = $totalTrackedCustomers - $returningCount;

        $repeatBookings = $returningCustomers->sum(fn (array $row) => $row['bookings']);
        $averageRepeatBookings = $returningCount > 0
            ? round($repeatBookings / $returningCount, 2)
            : 0.0;

        $averageRevenueReturning = $returningCount > 0
            ? round($returningCustomers->avg(fn (array $row) => $row['revenue']), 2)
            : 0.0;

        $ltv = $summaries->isNotEmpty()
            ? round((float) $summaries->avg(fn (array $row) => $row['revenue']), 2)
            : 0.0;

        return response()->json([
            'tracked_customers' => $totalTrackedCustomers,
            'returning_customers' => $returningCount,
            'single_booking_customers' => max($singleCount, 0),
            'average_repeat_bookings' => $averageRepeatBookings,
            'average_revenue_returning' => $averageRevenueReturning,
            'average_LTV' => $ltv,
        ]);
    }

    private function bookingQuery(?Carbon $rangeStart, ?Carbon $rangeEnd)
    {
        $query = Booking::query();
        $table = (new Booking())->getTable();

        if ($rangeStart) {
            $query->where(sprintf('%s.created_at', $table), '>=', $rangeStart->toDateTimeString());
        }

        if ($rangeEnd) {
            $query->where(sprintf('%s.created_at', $table), '<=', $rangeEnd->toDateTimeString());
        }

        return $query;
    }

    private function campaignStats(?Carbon $rangeStart, ?Carbon $rangeEnd): Collection
    {
        if (! Schema::hasTable('dacars_traffic_sources')) {
            return collect();
        }
        $query = TrafficSource::query()->select(['channel', 'cost', 'leads', 'conversions', 'start_date', 'end_date']);

        if ($rangeStart) {
            $query->where(function ($inner) use ($rangeStart) {
                $inner->whereNull('end_date')
                    ->orWhere('end_date', '>=', $rangeStart->toDateString());
            });
        }

        if ($rangeEnd) {
            $query->where(function ($inner) use ($rangeEnd) {
                $inner->whereNull('start_date')
                    ->orWhere('start_date', '<=', $rangeEnd->toDateString());
            });
        }

        $sources = $query->get();

        return $sources->groupBy('channel')->map(function (Collection $rows) {
            return [
                'cost' => (float) $rows->sum('cost'),
                'leads' => (int) $rows->sum('leads'),
                'conversions' => (int) $rows->sum('conversions'),
            ];
        });
    }

    private function computeAverageRating(?Carbon $rangeStart, ?Carbon $rangeEnd): float
    {
        if (! Schema::hasTable('dacars_feedback') || ! Schema::hasColumn('dacars_feedback', 'rating')) {
            return 0.0;
        }

        $query = DB::table('dacars_feedback');

        if (Schema::hasColumn('dacars_feedback', 'created_at')) {
            if ($rangeStart) {
                $query->where('created_at', '>=', $rangeStart->toDateTimeString());
            }
            if ($rangeEnd) {
                $query->where('created_at', '<=', $rangeEnd->toDateTimeString());
            }
        }

        $average = $query->avg('rating');

        return $average !== null ? round((float) $average, 2) : 0.0;
    }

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
}
