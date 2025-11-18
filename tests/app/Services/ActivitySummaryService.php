<?php

namespace App\Services;

use App\Models\Activity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ActivitySummaryService
{
    /**
     * @return array{week: string, start_date: string, end_date: string}
     */
    public function resolveWeekRange(?string $week, bool $defaultToPreviousWeek = false): array
    {
        $timezone = 'Europe/Bucharest';
        $now = CarbonImmutable::now($timezone);

        if ($week === null || $week === '') {
            $reference = $defaultToPreviousWeek ? $now->subWeek() : $now;
        } else {
            if (! preg_match('/^(\d{4})-W(\d{2})$/', $week, $matches)) {
                throw ValidationException::withMessages([
                    'week' => 'Parametrul week trebuie să fie în formatul ISO 8601 (YYYY-Www).',
                ]);
            }

            $year = (int) $matches[1];
            $weekNumber = (int) $matches[2];

            try {
                $reference = CarbonImmutable::now($timezone)->setISODate($year, $weekNumber);
            } catch (\Throwable $e) {
                throw ValidationException::withMessages([
                    'week' => 'Săptămâna specificată nu este validă.',
                ]);
            }
        }

        $start = $reference->startOfWeek(CarbonImmutable::MONDAY);
        $end = $reference->endOfWeek(CarbonImmutable::SUNDAY);

        return [
            'week' => sprintf('%d-W%02d', $start->isoWeekYear, $start->isoWeek()),
            'start_date' => $start->toDateString(),
            'end_date' => $end->toDateString(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildSummary(string $startDate, string $endDate, ?int $carId = null): array
    {
        $query = Activity::query()
            ->whereBetween('performed_at', [$startDate, $endDate]);

        if ($carId !== null) {
            $query->where('car_id', $carId);
        }

        $activities = $query->get();
        $totalCount = $activities->count();
        $amountPerActivity = Activity::AMOUNT_PER_ACTIVITY;

        $typeBreakdown = $activities
            ->groupBy(fn (Activity $activity) => $activity->type instanceof \BackedEnum ? $activity->type->value : $activity->type)
            ->map(fn ($group) => [
                'count' => $group->count(),
                'amount' => $group->count() * $amountPerActivity,
            ])->sortKeys()->toArray();

        $byDay = $activities
            ->groupBy(fn (Activity $activity) => Carbon::parse($activity->performed_at)->toDateString())
            ->map(fn ($group) => $group->count())
            ->toArray();

        $start = CarbonImmutable::parse($startDate, 'Europe/Bucharest');
        $end = CarbonImmutable::parse($endDate, 'Europe/Bucharest');
        $dayCursor = $start;
        $dayBreakdown = [];

        while ($dayCursor <= $end) {
            $date = $dayCursor->toDateString();
            $count = (int) ($byDay[$date] ?? 0);
            $dayBreakdown[] = [
                'date' => $date,
                'count' => $count,
                'amount' => $count * $amountPerActivity,
            ];
            $dayCursor = $dayCursor->addDay();
        }

        return [
            'activities_count' => $totalCount,
            'amount_per_activity' => $amountPerActivity,
            'total_amount' => $totalCount * $amountPerActivity,
            'breakdown_by_type' => $typeBreakdown,
            'breakdown_by_day' => $dayBreakdown,
        ];
    }
}
