<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AnalyticsEventResource;
use App\Services\Analytics\AnalyticsReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class AnalyticsReportController extends Controller
{
    public function __construct(private readonly AnalyticsReportService $reports) {}

    public function summary(Request $request): JsonResponse
    {
        [$from, $to] = $this->resolveRange($request);

        return response()->json($this->reports->summary($from, $to));
    }

    public function pages(Request $request): JsonResponse
    {
        [$from, $to] = $this->resolveRange($request);
        $limit = max(1, min($request->integer('limit', 10), 100));
        $eventType = $request->input('event_type');
        $country = $request->input('country');

        return response()->json([
            'range' => [
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
            ],
            'event_type' => $eventType,
            'country' => $country,
            'items' => $this->reports->topPages($from, $to, $limit, $eventType, $country),
        ]);
    }

    public function visitors(Request $request): JsonResponse
    {
        [$from, $to] = $this->resolveRange($request);
        $perPage = max(1, min($request->integer('per_page', 25), 100));
        $country = $request->input('country');

        $paginator = $this->reports->visitors($from, $to, $perPage, $country);

        return response()->json([
            'range' => [
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
            ],
            'country' => $country,
            'data' => $paginator->items(),
            'meta' => Arr::only($paginator->toArray(), [
                'current_page',
                'from',
                'last_page',
                'per_page',
                'to',
                'total',
            ]),
        ]);
    }

    public function visitor(string $visitorUuid, Request $request): JsonResponse
    {
        [$from, $to] = $this->resolveRange($request);
        $eventLimit = max(1, min($request->integer('limit', 100), 500));

        $summary = $this->reports->visitorSummary($visitorUuid, $from, $to, $eventLimit);

        $events = AnalyticsEventResource::collection($summary['recent_events'])->resolve();
        $summary['recent_events'] = $events;

        return response()->json($summary);
    }

    public function countries(Request $request): JsonResponse
    {
        [$from, $to] = $this->resolveRange($request);
        $limit = max(1, min($request->integer('limit', 20), 200));

        $distribution = $this->reports->countries($from, $to, $limit);

        return response()->json([
            'range' => [
                'from' => $from->toIso8601String(),
                'to' => $to->toIso8601String(),
            ],
            'total_events' => $distribution['total_events'],
            'items' => $distribution['items'],
        ]);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolveRange(Request $request): array
    {
        $defaultTo = CarbonImmutable::now();
        $defaultFrom = $defaultTo->subDays(max(1, min($request->integer('days', 7), 90)))->startOfDay();

        $from = $request->filled('from')
            ? CarbonImmutable::parse($request->input('from'))
            : $defaultFrom;
        $to = $request->filled('to')
            ? CarbonImmutable::parse($request->input('to'))
            : $defaultTo;

        if ($from->greaterThan($to)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }
}
