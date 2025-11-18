<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\AnalyticsEventResource;
use App\Models\AnalyticsEvent;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AnalyticsEventController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $query = AnalyticsEvent::query();

        if ($request->filled('visitor_uuid')) {
            $query->where('visitor_uuid', $request->input('visitor_uuid'));
        }

        if ($request->filled('session_uuid')) {
            $query->where('session_uuid', $request->input('session_uuid'));
        }

        if ($request->filled('event_type')) {
            $query->where('event_type', $request->input('event_type'));
        }

        if ($request->filled('interaction_target')) {
            $target = mb_strtolower($request->input('interaction_target'));
            $expression = $this->jsonValueExpression('$.interaction_target');

            $query->whereRaw("LOWER({$expression}) = ?", [$target]);
        }

        if ($request->filled('interaction_label')) {
            $label = '%'.mb_strtolower($request->input('interaction_label')).'%';
            $expression = $this->jsonValueExpression('$.interaction_label');

            $query->whereRaw("LOWER({$expression}) LIKE ?", [$label]);
        }

        if ($request->filled('country')) {
            $query->where('country', $request->input('country'));
        }

        if ($request->filled('car_id')) {
            $carId = $request->input('car_id');

            if (is_numeric($carId)) {
                $carId = (int) $carId;
            }

            $expression = $this->jsonValueExpression('$.additional.car_id');
            $sectionExpression = $this->jsonValueExpression('$.additional.section_additional.car_id');

            $query->where(function ($q) use ($carId, $expression, $sectionExpression) {
                $q->whereRaw("{$expression} = ?", [$carId])
                    ->orWhereRaw("{$sectionExpression} = ?", [$carId]);
            });
        }

        if ($request->filled('car_name')) {
            $carName = '%'.mb_strtolower($request->input('car_name')).'%';
            $expression = $this->jsonValueExpression('$.additional.car_name');
            $sectionExpression = $this->jsonValueExpression('$.additional.section_additional.car_name');

            $query->where(function ($q) use ($carName, $expression, $sectionExpression) {
                $q->whereRaw("LOWER({$expression}) LIKE ?", [$carName])
                    ->orWhereRaw("LOWER({$sectionExpression}) LIKE ?", [$carName]);
            });
        }

        if ($request->filled('car_license_plate')) {
            $license = '%'.mb_strtolower($request->input('car_license_plate')).'%';
            $expression = $this->jsonValueExpression('$.additional.car_license_plate');
            $sectionExpression = $this->jsonValueExpression('$.additional.section_additional.car_license_plate');

            $query->where(function ($q) use ($license, $expression, $sectionExpression) {
                $q->whereRaw("LOWER({$expression}) LIKE ?", [$license])
                    ->orWhereRaw("LOWER({$sectionExpression}) LIKE ?", [$license]);
            });
        }

        if ($request->filled('page_url')) {
            $page = $request->input('page_url');
            $query->where('page_url', 'like', "%{$page}%");
        }

        if ($request->filled('from')) {
            $query->where('occurred_at', '>=', CarbonImmutable::parse($request->input('from')));
        }

        if ($request->filled('to')) {
            $query->where('occurred_at', '<=', CarbonImmutable::parse($request->input('to')));
        }

        $perPage = max(1, min($request->integer('per_page', 50), 100));

        $events = $query
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->appends($request->query());

        return AnalyticsEventResource::collection($events)
            ->additional([
                'filters' => [
                    'visitor_uuid' => $request->input('visitor_uuid'),
                    'session_uuid' => $request->input('session_uuid'),
                    'event_type' => $request->input('event_type'),
                    'interaction_target' => $request->input('interaction_target'),
                    'interaction_label' => $request->input('interaction_label'),
                    'country' => $request->input('country'),
                    'page_url' => $request->input('page_url'),
                    'car_id' => $request->input('car_id'),
                    'car_name' => $request->input('car_name'),
                    'car_license_plate' => $request->input('car_license_plate'),
                    'from' => $request->input('from'),
                    'to' => $request->input('to'),
                ],
            ]);
    }

    public function show(AnalyticsEvent $analyticsEvent): AnalyticsEventResource
    {
        return new AnalyticsEventResource($analyticsEvent);
    }

    private function jsonValueExpression(string $path): string
    {
        $connection = AnalyticsEvent::query()->getConnection();
        $driver = $connection->getDriverName();
        $escapedPath = str_replace("'", "''", $path);

        if ($driver === 'sqlite') {
            return "json_extract(metadata, '{$escapedPath}')";
        }

        return "JSON_UNQUOTE(JSON_EXTRACT(metadata, '{$escapedPath}'))";
    }
}
