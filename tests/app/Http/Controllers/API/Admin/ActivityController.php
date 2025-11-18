<?php

namespace App\Http\Controllers\API\Admin;

use App\Enums\ActivityType;
use App\Http\Controllers\API\BaseCrudController;
use App\Http\Resources\ActivityResource;
use App\Jobs\DispatchActivityWeeklySummary;
use App\Models\Activity;
use App\Services\ActivityLogger;
use App\Services\ActivityService;
use App\Services\ActivitySummaryService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ActivityController extends BaseCrudController
{
    protected string $model = Activity::class;

    protected array $with = ['car', 'paidBy', 'createdBy'];

    protected array $allowedIncludes = ['car', 'paidBy', 'createdBy'];

    protected array $filterable = ['car_id', 'type'];

    protected ?string $resource = ActivityResource::class;

    protected string $cacheTag = 'activities';

    public function __construct(
        private readonly ActivityService $activityService,
        private readonly ActivitySummaryService $activitySummary,
        private readonly ActivityLogger $activityLogger
    ) {}

    public function index(Request $request, ?string $lang = null)
    {
        $this->validateIndexFilters($request);

        return parent::index($request, $lang);
    }

    public function store(Request $request)
    {
        $data = $this->validatePayload($request);

        $data['created_by'] = $request->user()?->getKey();

        $activity = $this->activityService->create($data);

        $this->cacheFlush(['activities']);

        return ActivityResource::make($activity)->response()->setStatusCode(201);
    }

    public function update(Request $request, int $id)
    {
        $activity = Activity::findOrFail($id);
        $data = $this->validatePayload($request, $activity);

        $activity = $this->activityService->update($activity, $data);

        $this->cacheFlush(['activities']);

        return ActivityResource::make($activity);
    }

    public function destroy(int $id)
    {
        $activity = Activity::findOrFail($id);
        $this->activityService->delete($activity);
        $this->cacheFlush(['activities']);

        return response()->json(['deleted' => true]);
    }

    public function weeklySummary(Request $request)
    {
        $data = Validator::make($request->all(), [
            'week' => ['nullable', 'string', 'regex:/^\d{4}-W\d{2}$/'],
            'car_id' => ['nullable', 'integer', 'exists:dacars_cars,id'],
        ])->validate();

        $range = $this->activitySummary->resolveWeekRange($data['week'] ?? null);

        $parts = [
            $range['week'],
            $data['car_id'] ?? 'all',
        ];
        $tags = ['activities'];
        $key = $this->cacheKey('weekly-summary', $parts, $tags);

        $payload = $this->cacheRemember($key, now()->addMinutes(10), function () use ($range, $data) {
            $summary = $this->activitySummary->buildSummary(
                $range['start_date'],
                $range['end_date'],
                $data['car_id'] ?? null
            );

            return array_merge($range, $summary);
        }, $tags);

        return response()->json(['data' => $payload]);
    }

    public function markPaid(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'week' => ['nullable', 'string', 'regex:/^\d{4}-W\d{2}$/'],
            'until' => ['nullable', 'date'],
            'car_id' => ['nullable', 'integer', 'exists:dacars_cars,id'],
            'activity_ids' => ['nullable', 'array', 'min:1'],
            'activity_ids.*' => ['integer', 'distinct', 'exists:dacars_activities,id'],
        ]);

        $validator->after(function ($validator) use ($request) {
            $week = $request->input('week');
            $until = $request->input('until');
            $activityIds = $request->input('activity_ids', []);

            $hasActivityIds = ! empty($activityIds);

            if ($hasActivityIds) {
                if ($week || $until) {
                    $validator->errors()->add('activity_ids', 'Nu poți specifica simultan activități individuale și un interval de timp.');
                }

                return;
            }

            if (($week && $until) || (! $week && ! $until)) {
                $validator->errors()->add('week', 'Trebuie să specifici exact o săptămână sau o dată limită.');
            }
        });

        $data = $validator->validate();

        $carId = $data['car_id'] ?? null;
        $range = null;
        $activityIds = $data['activity_ids'] ?? null;

        if (! empty($activityIds)) {
            $start = null;
            $end = null;
            $mode = 'selected';
        } elseif (! empty($data['week'])) {
            $range = $this->activitySummary->resolveWeekRange($data['week']);
            $start = CarbonImmutable::parse($range['start_date'], 'Europe/Bucharest');
            $end = CarbonImmutable::parse($range['end_date'], 'Europe/Bucharest');
            $mode = 'week';
        } else {
            $end = CarbonImmutable::parse($data['until'], 'Europe/Bucharest');
            $start = null;
            $mode = 'until';
        }

        $result = $this->activityService->markPaid($start, $end, $request->user(), $carId, $activityIds);

        $this->cacheFlush(['activities']);

        $context = [
            'mode' => $mode,
            'start_date' => $start?->toDateString(),
            'end_date' => $end?->toDateString(),
            'week' => $range['week'] ?? null,
            'car_id' => $carId,
            'marked_count' => $result['updated'],
            'activity_ids' => $activityIds,
        ];

        $this->activityLogger->log(
            'activities.mark_paid',
            sprintf('Au fost marcate ca achitate %d activități.', $result['updated']),
            $context
        );

        return response()->json([
            'data' => [
                'mode' => $mode,
                'marked_count' => $result['updated'],
                'paid_at' => $result['paid_at']->toIso8601String(),
                'range' => $mode === 'selected'
                    ? null
                    : [
                        'start_date' => $start?->toDateString(),
                        'end_date' => $end->toDateString(),
                        'week' => $range['week'] ?? null,
                    ],
                'car_id' => $carId,
                'activity_ids' => $activityIds,
            ],
        ]);
    }

    public function dispatchWeeklySummary(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'week' => ['nullable', 'string', 'regex:/^\d{4}-W\d{2}$/'],
            'channel' => ['required', 'string', Rule::in(['email', 'slack', 'whatsapp'])],
            'recipients' => ['nullable', 'array'],
            'recipients.*' => ['string', 'max:255'],
            'include_breakdown' => ['sometimes', 'boolean'],
        ]);

        $validator->after(function ($validator) use ($request) {
            $channel = $request->input('channel');
            $recipients = $request->input('recipients', []);

            if (in_array($channel, ['email', 'whatsapp'], true) && empty($recipients)) {
                $validator->errors()->add('recipients', 'Canalul selectat necesită specificarea destinatarilor.');
            }
        });

        $data = $validator->validate();

        $range = $this->activitySummary->resolveWeekRange($data['week'] ?? null, true);
        $includeBreakdown = (bool) ($data['include_breakdown'] ?? false);
        $recipients = $data['recipients'] ?? [];
        $channel = $data['channel'];

        $jobId = 'activity-summary-'.Str::uuid();

        Cache::put(DispatchActivityWeeklySummary::cacheKey($jobId), [
            'job_id' => $jobId,
            'status' => 'queued',
            'channel' => $channel,
            'recipients' => $recipients,
            'week' => $range['week'],
            'queued_at' => now()->toIso8601String(),
            'include_breakdown' => $includeBreakdown,
        ], now()->addDay());

        DispatchActivityWeeklySummary::dispatch($range, $channel, $recipients, $includeBreakdown, $jobId);

        return response()->json([
            'data' => [
                'week' => $range['week'],
                'channel' => $channel,
                'recipients' => $recipients,
                'queued_job_id' => $jobId,
            ],
        ], 202);
    }

    protected function applyFilters(Builder $query, Request $request): Builder
    {
        $query = parent::applyFilters($query, $request);

        $week = $request->query('week');
        $from = $request->query('from');
        $to = $request->query('to');

        if ($week) {
            $range = $this->activitySummary->resolveWeekRange($week);
            $query->whereBetween('performed_at', [$range['start_date'], $range['end_date']]);
        } else {
            if ($from) {
                $query->whereDate('performed_at', '>=', $from);
            }

            if ($to) {
                $query->whereDate('performed_at', '<=', $to);
            }
        }

        return $query;
    }

    private function validateIndexFilters(Request $request): void
    {
        $validator = Validator::make($request->query(), [
            'week' => ['nullable', 'string', 'regex:/^\d{4}-W\d{2}$/'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'car_id' => ['nullable', 'integer', 'exists:dacars_cars,id'],
            'type' => ['nullable', 'string', Rule::in(ActivityType::values())],
        ]);

        $validator->after(function ($validator) use ($request) {
            $from = $request->query('from');
            $to = $request->query('to');

            if ($from && $to) {
                $fromDate = Carbon::parse($from);
                $toDate = Carbon::parse($to);

                if ($fromDate->gt($toDate)) {
                    $validator->errors()->add('from', 'Data de început trebuie să fie înainte de data de final.');
                }
            }
        });

        $validator->validate();
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePayload(Request $request, ?Activity $activity = null): array
    {
        $rules = [
            'car_id' => [$activity ? 'sometimes' : 'required', 'integer', 'exists:dacars_cars,id'],
            'performed_at' => [$activity ? 'sometimes' : 'required', 'date'],
            'type' => [$activity ? 'sometimes' : 'required', Rule::in(ActivityType::values())],
            'notes' => ['nullable', 'string', 'max:500'],
        ];

        $data = Validator::make($request->all(), $rules)->validate();

        $carId = $data['car_id'] ?? $activity?->car_id;
        $performedAtInput = $data['performed_at'] ?? $activity?->performed_at?->toDateString();

        if ($carId === null || $performedAtInput === null) {
            throw ValidationException::withMessages([
                'car_id' => 'Carul și data activității sunt obligatorii.',
            ]);
        }

        $performedAt = Carbon::parse($performedAtInput, 'Europe/Bucharest');

        $this->activityService->ensureDateInWindow($performedAt);
        $this->activityService->ensureDailyLimit($carId, $performedAt, $activity?->id);

        $data['performed_at'] = $performedAt->toDateString();

        return $data;
    }
}
