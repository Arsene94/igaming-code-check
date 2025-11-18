<?php

namespace App\Jobs;

use App\Models\Activity;
use App\Services\ActivityLogger;
use App\Services\ActivitySummaryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class DispatchActivityWeeklySummary implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $range
     * @param  array<int, string>  $recipients
     */
    public function __construct(
        private readonly array $range,
        private readonly string $channel,
        private readonly array $recipients,
        private readonly bool $includeBreakdown,
        private readonly string $jobId
    ) {}

    public static function cacheKey(string $jobId): string
    {
        return sprintf('activity-weekly-summary:%s', $jobId);
    }

    public function handle(ActivitySummaryService $summaryService, ActivityLogger $logger): void
    {
        $summary = $summaryService->buildSummary(
            $this->range['start_date'],
            $this->range['end_date']
        );

        if (! $this->includeBreakdown) {
            unset($summary['breakdown_by_type'], $summary['breakdown_by_day']);
        }

        $payload = [
            'job_id' => $this->jobId,
            'status' => 'completed',
            'channel' => $this->channel,
            'recipients' => $this->recipients,
            'week' => $this->range['week'],
            'dispatched_at' => now()->toIso8601String(),
            'summary' => $summary,
        ];

        Cache::put(static::cacheKey($this->jobId), $payload, now()->addDay());

        $logger->log(
            'activities.weekly_summary_dispatched',
            sprintf('Sumar activități %s trimis via %s', $this->range['week'], $this->channel),
            [
                'job_id' => $this->jobId,
                'channel' => $this->channel,
                'recipients' => $this->recipients,
                'week' => $this->range['week'],
                'include_breakdown' => $this->includeBreakdown,
                'summary' => $summary,
            ],
            [
                'subject_type' => Activity::class,
                'subject_id' => null,
                'subject_label' => sprintf('weekly-summary-%s', $this->range['week']),
            ]
        );
    }
}
