<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\ExpenseRecurrence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExpenseService
{
    public const ALLOWED_TYPES = ['spalat', 'parcare', 'service', 'casa', 'marketing', 'altele'];

    public function create(array $data): Expense
    {
        return DB::transaction(function () use ($data) {
            $isRecurring = (bool) ($data['is_recurring'] ?? false);
            $spentAt = $this->parseDate($data['spent_at'] ?? null);
            $endsOn = isset($data['ends_on']) ? $this->parseNullableDate($data['ends_on']) : null;
            $creatorId = auth()->id();

            if ($endsOn && $endsOn->lt($spentAt)) {
                throw ValidationException::withMessages([
                    'ends_on' => 'Recurrence end date must be on or after the spending date.',
                ]);
            }

            $attributes = [
                'car_id' => $data['car_id'] ?? null,
                'type' => $data['type'],
                'description' => $data['description'] ?? null,
                'amount' => $data['amount'],
                'spent_at' => $spentAt->toDateString(),
                'is_recurring' => $isRecurring,
                'created_by' => $creatorId,
            ];

            $recurrence = null;

            if ($isRecurring) {
                $recurrence = ExpenseRecurrence::create([
                    'type' => $data['type'],
                    'description' => $data['description'] ?? null,
                    'amount' => $data['amount'],
                    'car_id' => $data['car_id'] ?? null,
                    'day_of_month' => $spentAt->day,
                    'starts_on' => $spentAt->toDateString(),
                    'ends_on' => $endsOn?->toDateString(),
                    'last_generated_period' => $spentAt->copy()->startOfMonth()->toDateString(),
                    'is_active' => true,
                ]);

                $attributes['recurrence_id'] = $recurrence->id;
            }

            $expense = Expense::create($attributes);

            if ($recurrence) {
                $this->generateForRecurrence($recurrence, Carbon::now()->startOfMonth(), $creatorId);
            }

            return $expense->fresh(['recurrence', 'car']);
        });
    }

    public function update(Expense $expense, array $data): Expense
    {
        return DB::transaction(function () use ($expense, $data) {
            $originalSpentAt = $expense->spent_at ? $expense->spent_at->copy() : null;
            $spentAt = array_key_exists('spent_at', $data)
                ? $this->parseDate($data['spent_at'])
                : $originalSpentAt;

            $attributes = $this->extractExpenseAttributes($data, $spentAt);

            if ($expense->is_recurring && $expense->recurrence) {
                $this->updateRecurrenceFromExpense($expense, $data, $spentAt, $originalSpentAt);
            }

            $expense->fill($attributes);
            $expense->save();

            if ($expense->is_recurring && $expense->recurrence) {
                $this->syncFutureOccurrences($expense->recurrence->fresh(), $expense->fresh(), $spentAt, $originalSpentAt);
            }

            return $expense->fresh(['recurrence', 'car']);
        });
    }

    public function delete(Expense $expense): void
    {
        DB::transaction(function () use ($expense): void {
            if ($expense->recurrence) {
                $expense->recurrence->delete();
            } else {
                $expense->delete();
            }
        });
    }

    public function generateMissingOccurrences(?Carbon $targetMonth = null): bool
    {
        $target = ($targetMonth ?: Carbon::now())->copy()->startOfMonth();
        $generated = false;

        ExpenseRecurrence::query()
            ->where('is_active', true)
            ->chunkById(100, function ($recurrences) use (&$generated, $target): void {
                foreach ($recurrences as $recurrence) {
                    if ($this->generateForRecurrence($recurrence, $target)) {
                        $generated = true;
                    }
                }
            });

        return $generated;
    }

    protected function updateRecurrenceFromExpense(Expense $expense, array $data, ?Carbon $newSpentAt, ?Carbon $originalSpentAt): void
    {
        $recurrence = $expense->recurrence;

        $updates = [];
        foreach (['type', 'description', 'amount', 'car_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $updates[$field] = $data[$field];
            }
        }

        if (array_key_exists('ends_on', $data)) {
            $endsOn = $this->parseNullableDate($data['ends_on']);
            if ($endsOn && $newSpentAt && $endsOn->lt($newSpentAt)) {
                throw ValidationException::withMessages([
                    'ends_on' => 'Recurrence end date must be on or after the spending date.',
                ]);
            }
            $updates['ends_on'] = $endsOn?->toDateString();
        }

        if ($newSpentAt) {
            $updates['day_of_month'] = $newSpentAt->day;

            if ($recurrence->starts_on && $originalSpentAt && $originalSpentAt->isSameDay($recurrence->starts_on)) {
                $updates['starts_on'] = $newSpentAt->toDateString();
            }
        }

        if (! empty($updates)) {
            $recurrence->fill($updates);
            $recurrence->save();
        }
    }

    protected function syncFutureOccurrences(ExpenseRecurrence $recurrence, Expense $expense, ?Carbon $newSpentAt, ?Carbon $originalSpentAt): void
    {
        $reference = $newSpentAt ?? $expense->spent_at ?? Carbon::now();
        $dayChanged = $newSpentAt && $originalSpentAt && $newSpentAt->day !== $originalSpentAt->day;

        if ($dayChanged) {
            $recurrence->expenses()
                ->where('id', '!=', $expense->id)
                ->whereDate('spent_at', '>', $reference->toDateString())
                ->delete();

            $recurrence->last_generated_period = $reference->copy()->startOfMonth()->toDateString();
            $recurrence->save();

            $this->generateForRecurrence($recurrence->fresh(), Carbon::now()->startOfMonth(), $expense->created_by);

            return;
        }

        $futureUpdate = [
            'type' => $expense->type,
            'description' => $expense->description,
            'amount' => $expense->amount,
            'car_id' => $expense->car_id,
        ];

        $recurrence->expenses()
            ->where('id', '!=', $expense->id)
            ->whereDate('spent_at', '>', $reference->toDateString())
            ->update($futureUpdate);

        if ($recurrence->last_generated_period === null || Carbon::parse($recurrence->last_generated_period)->lt($reference->copy()->startOfMonth())) {
            $recurrence->last_generated_period = $reference->copy()->startOfMonth()->toDateString();
            $recurrence->save();
        }

        $this->generateForRecurrence($recurrence->fresh(), Carbon::now()->startOfMonth(), $expense->created_by);
    }

    protected function extractExpenseAttributes(array $data, ?Carbon $spentAt): array
    {
        $fields = ['type', 'description', 'amount', 'car_id'];
        $attributes = array_intersect_key($data, array_flip($fields));

        if ($spentAt) {
            $attributes['spent_at'] = $spentAt->toDateString();
        }

        return $attributes;
    }

    protected function parseDate(?string $value): Carbon
    {
        return $value ? Carbon::parse($value) : Carbon::now();
    }

    protected function parseNullableDate($value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse($value);
    }

    public function generateForRecurrence(ExpenseRecurrence $recurrence, Carbon $targetMonth, ?int $createdById = null): bool
    {
        if (! $recurrence->is_active) {
            return false;
        }

        $target = $targetMonth->copy()->startOfMonth();

        if ($createdById === null) {
            $createdById = $recurrence->expenses()
                ->whereNotNull('created_by')
                ->orderBy('spent_at')
                ->value('created_by');
        }

        $current = $recurrence->last_generated_period
            ? Carbon::parse($recurrence->last_generated_period)->startOfMonth()
            : Carbon::parse($recurrence->starts_on ?? Carbon::now())->startOfMonth()->subMonth();

        $cutoff = $recurrence->ends_on ? Carbon::parse($recurrence->ends_on)->startOfMonth() : null;
        $created = false;

        while ($current->lt($target)) {
            $current = $current->copy()->addMonthNoOverflow();

            if ($cutoff && $current->gt($cutoff)) {
                break;
            }

            $day = min($recurrence->day_of_month, $current->daysInMonth);
            $spentDate = $current->copy()->setDay($day);

            $exists = Expense::query()
                ->where('recurrence_id', $recurrence->id)
                ->whereDate('spent_at', $spentDate->toDateString())
                ->exists();

            if (! $exists) {
                Expense::create([
                    'recurrence_id' => $recurrence->id,
                    'car_id' => $recurrence->car_id,
                    'type' => $recurrence->type,
                    'description' => $recurrence->description,
                    'amount' => $recurrence->amount,
                    'spent_at' => $spentDate->toDateString(),
                    'is_recurring' => true,
                    'created_by' => $createdById,
                ]);
                $created = true;
            }

            $recurrence->last_generated_period = $current->toDateString();
            $recurrence->save();
        }

        return $created;
    }
}
