<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsEvent;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class AnalyticsReportService
{
    public function summary(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $baseQuery = AnalyticsEvent::query()->whereBetween('occurred_at', [$from, $to]);

        $totalEvents = (int) (clone $baseQuery)->count();
        $uniqueVisitors = (int) (clone $baseQuery)->distinct('visitor_uuid')->count('visitor_uuid');
        $uniqueSessions = (int) (clone $baseQuery)
            ->whereNotNull('session_uuid')
            ->distinct('session_uuid')
            ->count('session_uuid');

        $eventsByTypeItems = (clone $baseQuery)
            ->select('event_type', DB::raw('COUNT(*) as total'))
            ->groupBy('event_type')
            ->orderByDesc('total')
            ->get()
            ->map(function ($row) use ($totalEvents) {
                $total = (int) $row->total;

                return [
                    'type' => $row->event_type,
                    'total_events' => $total,
                    'share' => $totalEvents > 0 ? round($total / $totalEvents, 4) : 0.0,
                ];
            })
            ->values()
            ->all();

        $averageEventsPerVisitor = $uniqueVisitors > 0 ? round($totalEvents / $uniqueVisitors, 2) : 0.0;
        $averageEventsPerSession = $uniqueSessions > 0 ? round($totalEvents / $uniqueSessions, 2) : 0.0;

        $dailyActivity = (clone $baseQuery)
            ->selectRaw('DATE(occurred_at) as date')
            ->selectRaw('COUNT(*) as total_events')
            ->selectRaw('COUNT(DISTINCT visitor_uuid) as unique_visitors')
            ->groupBy('date')
            ->orderBy('date')
            ->get()
            ->map(fn ($row) => [
                'date' => CarbonImmutable::parse($row->date)->toDateString(),
                'total_events' => (int) $row->total_events,
                'unique_visitors' => (int) $row->unique_visitors,
            ])
            ->values()
            ->all();

        $topPages = $this->topPages($from, $to, 10);
        $countries = $this->countries($from, $to, 10);

        $scrollMetrics = $this->scrollMetrics($from, $to);

        return [
            'range' => [
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
            ],
            'totals' => [
                'events' => $totalEvents,
                'unique_visitors' => $uniqueVisitors,
                'unique_sessions' => $uniqueSessions,
                'average_events_per_visitor' => $averageEventsPerVisitor,
                'average_events_per_session' => $averageEventsPerSession,
            ],
            'events_by_type' => [
                'total_events' => $totalEvents,
                'items' => $eventsByTypeItems,
            ],
            'daily_activity' => $dailyActivity,
            'top_pages' => $topPages,
            'countries' => $countries,
            'scroll' => $scrollMetrics,
        ];
    }

    public function topPages(
        CarbonImmutable $from,
        CarbonImmutable $to,
        int $limit = 10,
        ?string $eventType = null,
        ?string $country = null
    ): array
    {
        $limit = max(1, min($limit, 100));

        $baseQuery = AnalyticsEvent::query()
            ->whereBetween('occurred_at', [$from, $to]);

        if ($eventType) {
            $baseQuery->where('event_type', $eventType);
        }

        if ($country) {
            $baseQuery->where('country', $country);
        }

        $totalEvents = (clone $baseQuery)->count();

        return (clone $baseQuery)
            ->select('page_url')
            ->selectRaw('COUNT(*) as total_events')
            ->selectRaw('COUNT(DISTINCT visitor_uuid) as unique_visitors')
            ->groupBy('page_url')
            ->orderByDesc('total_events')
            ->limit($limit)
            ->get()
            ->map(function ($row) use ($totalEvents) {
                $total = (int) $row->total_events;

                return [
                    'page_url' => $row->page_url,
                    'total_events' => $total,
                    'unique_visitors' => (int) $row->unique_visitors,
                    'share' => $totalEvents > 0 ? round($total / $totalEvents, 4) : 0.0,
                ];
            })
            ->values()
            ->all();
    }

    public function countries(CarbonImmutable $from, CarbonImmutable $to, int $limit = 10): array
    {
        $limit = max(1, min($limit, 200));

        $baseQuery = AnalyticsEvent::query()
            ->whereBetween('occurred_at', [$from, $to]);

        $totalEvents = (int) (clone $baseQuery)->count();

        $items = (clone $baseQuery)
            ->select('country')
            ->selectRaw('COUNT(*) as total_events')
            ->selectRaw('COUNT(DISTINCT visitor_uuid) as unique_visitors')
            ->groupBy('country')
            ->orderByDesc('total_events')
            ->limit($limit)
            ->get()
            ->map(function ($row) use ($totalEvents) {
                $total = (int) $row->total_events;

                return [
                    'country' => $row->country,
                    'total_events' => $total,
                    'unique_visitors' => (int) $row->unique_visitors,
                    'share' => $totalEvents > 0 ? round($total / $totalEvents, 4) : 0.0,
                ];
            })
            ->values()
            ->all();

        return [
            'total_events' => $totalEvents,
            'items' => $items,
        ];
    }

    public function visitors(
        CarbonImmutable $from,
        CarbonImmutable $to,
        int $perPage = 25,
        ?string $country = null
    ): LengthAwarePaginator
    {
        $perPage = max(1, min($perPage, 100));

        $query = AnalyticsEvent::query()
            ->from('dacars_analytics_events as events')
            ->select('events.visitor_uuid')
            ->selectRaw('COUNT(*) as total_events')
            ->selectRaw('COUNT(DISTINCT events.session_uuid) as total_sessions')
            ->selectRaw('MIN(events.occurred_at) as first_seen')
            ->selectRaw('MAX(events.occurred_at) as last_seen')
            ->selectSub(function ($sub) {
                $sub->from('dacars_analytics_events as latest')
                    ->select('latest.country')
                    ->whereColumn('latest.visitor_uuid', 'events.visitor_uuid')
                    ->orderByDesc('latest.occurred_at')
                    ->orderByDesc('latest.id')
                    ->limit(1);
            }, 'last_country')
            ->whereBetween('events.occurred_at', [$from, $to])
            ->when($country, fn ($q) => $q->where('events.country', $country))
            ->groupBy('events.visitor_uuid')
            ->orderByDesc('total_events');

        $paginator = $query->paginate($perPage);

        $paginator->getCollection()->transform(function ($row) {
            return [
                'visitor_uuid' => $row->visitor_uuid,
                'total_events' => (int) $row->total_events,
                'total_sessions' => (int) $row->total_sessions,
                'first_seen' => CarbonImmutable::parse($row->first_seen)->toIso8601String(),
                'last_seen' => CarbonImmutable::parse($row->last_seen)->toIso8601String(),
                'last_country' => $row->last_country,
            ];
        });

        return $paginator;
    }

    public function visitorSummary(string $visitorUuid, CarbonImmutable $from, CarbonImmutable $to, int $eventLimit = 100): array
    {
        $eventLimit = max(1, min($eventLimit, 500));

        $baseQuery = AnalyticsEvent::query()
            ->where('visitor_uuid', $visitorUuid)
            ->whereBetween('occurred_at', [$from, $to]);

        $firstEvent = (clone $baseQuery)->orderBy('occurred_at')->first();
        $lastEvent = (clone $baseQuery)->orderByDesc('occurred_at')->first();
        $totalEvents = (clone $baseQuery)->count();

        $eventsByType = (clone $baseQuery)
            ->select('event_type', DB::raw('COUNT(*) as total'))
            ->groupBy('event_type')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'type' => $row->event_type,
                'total' => (int) $row->total,
            ])
            ->values()
            ->all();

        $pages = (clone $baseQuery)
            ->select('page_url', DB::raw('COUNT(*) as total'))
            ->groupBy('page_url')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'page_url' => $row->page_url,
                'total_events' => (int) $row->total,
            ])
            ->values()
            ->all();

        $countries = (clone $baseQuery)
            ->select('country', DB::raw('COUNT(*) as total'))
            ->groupBy('country')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'country' => $row->country,
                'total_events' => (int) $row->total,
            ])
            ->values()
            ->all();

        $sessions = (clone $baseQuery)
            ->select('session_uuid')
            ->selectRaw('COUNT(*) as total_events')
            ->selectRaw('MIN(occurred_at) as first_seen')
            ->selectRaw('MAX(occurred_at) as last_seen')
            ->groupBy('session_uuid')
            ->orderByDesc('last_seen')
            ->get()
            ->map(fn ($row) => [
                'session_uuid' => $row->session_uuid,
                'total_events' => (int) $row->total_events,
                'first_seen' => $row->first_seen ? CarbonImmutable::parse($row->first_seen)->toIso8601String() : null,
                'last_seen' => $row->last_seen ? CarbonImmutable::parse($row->last_seen)->toIso8601String() : null,
            ])
            ->values()
            ->all();

        $recentEvents = (clone $baseQuery)
            ->orderByDesc('occurred_at')
            ->limit($eventLimit)
            ->get();

        return [
            'visitor_uuid' => $visitorUuid,
            'range' => [
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
            ],
            'totals' => [
                'events' => $totalEvents,
                'pages' => count($pages),
                'first_seen' => $firstEvent?->occurred_at?->toIso8601String(),
                'last_seen' => $lastEvent?->occurred_at?->toIso8601String(),
            ],
            'events_by_type' => $eventsByType,
            'pages' => $pages,
            'countries' => $countries,
            'sessions' => $sessions,
            'recent_events' => $recentEvents,
        ];
    }

    private function scrollMetrics(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $scrollEvents = AnalyticsEvent::query()
            ->whereBetween('occurred_at', [$from, $to])
            ->where('event_type', 'scroll')
            ->get(['metadata'])
            ->map(function (AnalyticsEvent $event) {
                $metadata = $event->metadata ?? [];

                if (! is_array($metadata)) {
                    $metadata = (array) $metadata;
                }

                $percentage = $this->extractNumericFloat($metadata, 'scroll_percentage');
                $pixels = $this->extractNumericFloat($metadata, 'scroll_pixels');

                if ($percentage === null && $pixels === null) {
                    return null;
                }

                return [
                    'percentage' => $percentage,
                    'pixels' => $pixels,
                ];
            })
            ->filter();

        if ($scrollEvents->isEmpty()) {
            return [
                'events' => 0,
                'average_percentage' => 0.0,
                'max_percentage' => 0.0,
                'average_pixels' => 0.0,
                'max_pixels' => 0.0,
            ];
        }

        $percentages = $scrollEvents
            ->pluck('percentage')
            ->filter(fn ($value) => $value !== null)
            ->values();

        $pixels = $scrollEvents
            ->pluck('pixels')
            ->filter(fn ($value) => $value !== null)
            ->values();

        return [
            'events' => $scrollEvents->count(),
            'average_percentage' => $percentages->isNotEmpty() ? round($percentages->avg(), 2) : 0.0,
            'max_percentage' => $percentages->isNotEmpty() ? round($percentages->max(), 2) : 0.0,
            'average_pixels' => $pixels->isNotEmpty() ? round($pixels->avg(), 2) : 0.0,
            'max_pixels' => $pixels->isNotEmpty() ? round($pixels->max(), 2) : 0.0,
        ];
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function extractNumericFloat(array $metadata, string $key): ?float
    {
        $value = data_get($metadata, $key);

        if ($value === null) {
            $value = data_get($metadata, "additional.{$key}");
        }

        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (float) $value : null;
    }
}
