<?php

namespace App\Services;

use App\Models\Activity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class ActivityService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Activity
    {
        $activity = new Activity($data);
        $activity->amount = Activity::AMOUNT_PER_ACTIVITY;
        $activity->save();

        return $activity->fresh(['car', 'createdBy', 'paidBy']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Activity $activity, array $data): Activity
    {
        $activity->fill($data);
        $activity->amount = Activity::AMOUNT_PER_ACTIVITY;
        $activity->save();

        return $activity->fresh(['car', 'createdBy', 'paidBy']);
    }

    public function delete(Activity $activity): void
    {
        $activity->delete();
    }

    public function ensureDateInWindow(Carbon $date): void
    {
        $now = Carbon::now('Europe/Bucharest')->startOfDay();
        $earliest = $now->clone()->subDays(90);
        $latest = $now->clone()->addDays(90);

        if ($date->lt($earliest) || $date->gt($latest)) {
            throw ValidationException::withMessages([
                'performed_at' => 'Data activității trebuie să fie în intervalul ±90 de zile față de data curentă.',
            ]);
        }
    }

    public function ensureDailyLimit(int $carId, Carbon $date, ?int $ignoreId = null): void
    {
        $count = Activity::query()
            ->where('car_id', $carId)
            ->whereDate('performed_at', $date->toDateString())
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->count();

        if ($count >= Activity::DAILY_LIMIT_PER_CAR) {
            throw ValidationException::withMessages([
                'performed_at' => sprintf(
                    'Limita de %d activități pe zi pentru această mașină a fost depășită.',
                    Activity::DAILY_LIMIT_PER_CAR
                ),
            ]);
        }
    }

    /**
     * @param  array<int>|null  $activityIds
     * @return array{updated: int, paid_at: CarbonImmutable}
     */
    public function markPaid(
        ?CarbonImmutable $start,
        ?CarbonImmutable $end,
        User $user,
        ?int $carId = null,
        ?array $activityIds = null
    ): array {
        $query = Activity::query()
            ->whereNull('paid_at');

        if (! empty($activityIds)) {
            $query->whereIn('id', $activityIds);

            if ($carId !== null) {
                $query->where('car_id', $carId);
            }
        } else {
            if ($end === null) {
                throw new \InvalidArgumentException('End date is required when marking activities by interval.');
            }

            $query->whereDate('performed_at', '<=', $end->toDateString());

            if ($start) {
                $query->whereDate('performed_at', '>=', $start->toDateString());
            }

            if ($carId !== null) {
                $query->where('car_id', $carId);
            }
        }

        $paidAt = CarbonImmutable::now('Europe/Bucharest');

        $updated = $query->update([
            'paid_at' => $paidAt,
            'paid_by' => $user->getKey(),
        ]);

        return [
            'updated' => $updated,
            'paid_at' => $paidAt,
        ];
    }
}
