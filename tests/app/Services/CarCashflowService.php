<?php

namespace App\Services;

use App\Models\CarCashflow;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CarCashflowService
{
    public const DIRECTIONS = ['income', 'expense'];

    public const PAYMENT_METHODS = ['cash', 'card', 'cash_card'];

    public const EXPENSE_TYPES = [
        'car',
        'house',
        'parking_wash',
        'marketing',
        'company_operations',
        'salary',
        'fuel',
        'other',
    ];

    public function __construct(private readonly ActivityLogger $activityLogger) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): CarCashflow
    {
        return DB::transaction(function () use ($data) {
            $normalized = $this->normalizeAmounts($data);
            $payload = array_merge($data, $normalized);
            $this->assertValidAssociation($payload);
            $payload['created_by'] = $data['created_by'] ?? auth()->id();

            $cashflow = CarCashflow::create(Arr::only($payload, [
                'car_id',
                'direction',
                'expense_type',
                'description',
                'payment_method',
                'cash_amount',
                'card_amount',
                'total_amount',
                'occurred_on',
                'created_by',
            ]));

            $this->activityLogger->log(
                'car_cashflows.created',
                sprintf(
                    '%s (%s) în valoare de %.2f RON a fost înregistrat.',
                    ucfirst($cashflow->direction),
                    $this->formatCarLabel($cashflow->car_id),
                    $cashflow->total_amount
                ),
                [
                    'car_id' => $cashflow->car_id,
                    'car_label' => $this->formatCarLabel($cashflow->car_id),
                    'direction' => $cashflow->direction,
                    'expense_type' => $cashflow->expense_type,
                    'payment_method' => $cashflow->payment_method,
                    'total_amount' => (float) $cashflow->total_amount,
                    'cash_amount' => (float) $cashflow->cash_amount,
                    'card_amount' => (float) $cashflow->card_amount,
                    'occurred_on' => $cashflow->occurred_on?->toDateTimeString(),
                ],
                [
                    'subject_type' => CarCashflow::class,
                    'subject_id' => $cashflow->id,
                    'subject_label' => sprintf('%s #%d', ucfirst($cashflow->direction), $cashflow->id),
                ]
            );

            return $cashflow->fresh(['car', 'createdBy']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(CarCashflow $cashflow, array $data): CarCashflow
    {
        return DB::transaction(function () use ($cashflow, $data) {
            $normalized = $this->normalizeAmounts($data, $cashflow);
            $payload = array_merge($data, $normalized);
            $this->assertValidAssociation($payload, $cashflow);

            $cashflow->fill($payload);
            $cashflow->save();

            $this->activityLogger->log(
                'car_cashflows.updated',
                sprintf(
                    'Cashflow #%d (%s) a fost actualizat.',
                    $cashflow->id,
                    $this->formatCarLabel($cashflow->car_id)
                ),
                [
                    'car_id' => $cashflow->car_id,
                    'car_label' => $this->formatCarLabel($cashflow->car_id),
                    'direction' => $cashflow->direction,
                    'expense_type' => $cashflow->expense_type,
                    'payment_method' => $cashflow->payment_method,
                    'total_amount' => (float) $cashflow->total_amount,
                    'cash_amount' => (float) $cashflow->cash_amount,
                    'card_amount' => (float) $cashflow->card_amount,
                    'occurred_on' => $cashflow->occurred_on?->toDateTimeString(),
                ],
                [
                    'subject_type' => CarCashflow::class,
                    'subject_id' => $cashflow->id,
                    'subject_label' => sprintf('%s #%d', ucfirst($cashflow->direction), $cashflow->id),
                ]
            );

            return $cashflow->fresh(['car', 'createdBy']);
        });
    }

    public function delete(CarCashflow $cashflow): void
    {
        DB::transaction(function () use ($cashflow): void {
            $context = [
                'car_id' => $cashflow->car_id,
                'car_label' => $this->formatCarLabel($cashflow->car_id),
                'direction' => $cashflow->direction,
                'expense_type' => $cashflow->expense_type,
                'payment_method' => $cashflow->payment_method,
                'total_amount' => (float) $cashflow->total_amount,
                'cash_amount' => (float) $cashflow->cash_amount,
                'card_amount' => (float) $cashflow->card_amount,
                'occurred_on' => $cashflow->occurred_on?->toDateTimeString(),
            ];

            $subjectId = $cashflow->id;
            $cashflow->delete();

            $this->activityLogger->log(
                'car_cashflows.deleted',
                sprintf('Cashflow #%d a fost șters.', $subjectId),
                $context,
                [
                    'subject_type' => CarCashflow::class,
                    'subject_id' => $subjectId,
                    'subject_label' => sprintf('%s #%d', ucfirst($context['direction']), $subjectId),
                ]
            );
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{payment_method: string, cash_amount: float, card_amount: float, total_amount: float}
     */
    private function normalizeAmounts(array $data, ?CarCashflow $existing = null): array
    {
        $paymentMethod = $data['payment_method'] ?? $existing?->payment_method;
        if (! $paymentMethod) {
            throw ValidationException::withMessages([
                'payment_method' => 'Tipul de plată este obligatoriu.',
            ]);
        }

        if (! in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Tip de plată necunoscut.',
            ]);
        }

        $amount = array_key_exists('total_amount', $data)
            ? $this->toFloat($data['total_amount'])
            : ($data['amount'] ?? null);

        if ($amount !== null) {
            $amount = $this->toFloat($amount);
        }

        if ($amount === null) {
            $amount = $existing?->total_amount;
        }

        if ($amount === null) {
            throw ValidationException::withMessages([
                'total_amount' => 'Valoarea totală este obligatorie.',
            ]);
        }

        if ($amount < 0) {
            throw ValidationException::withMessages([
                'total_amount' => 'Valoarea totală trebuie să fie pozitivă.',
            ]);
        }

        $methodChanged = $existing && array_key_exists('payment_method', $data)
            ? $existing->payment_method !== $data['payment_method']
            : false;

        $cash = $existing?->cash_amount;
        $card = $existing?->card_amount;

        if (array_key_exists('cash_amount', $data)) {
            $cash = $this->toFloat($data['cash_amount']);
        }

        if (array_key_exists('card_amount', $data)) {
            $card = $this->toFloat($data['card_amount']);
        }

        $cash = $cash ?? 0.0;
        $card = $card ?? 0.0;

        if ($paymentMethod === 'cash') {
            if (! array_key_exists('cash_amount', $data) && (! $existing || $methodChanged)) {
                $cash = $amount;
            }

            if ($cash <= 0) {
                throw ValidationException::withMessages([
                    'cash_amount' => 'Pentru plățile cash trebuie să existe o sumă pozitivă.',
                ]);
            }

            $card = 0.0;
        } elseif ($paymentMethod === 'card') {
            if (! array_key_exists('card_amount', $data) && (! $existing || $methodChanged)) {
                $card = $amount;
            }

            if ($card <= 0) {
                throw ValidationException::withMessages([
                    'card_amount' => 'Pentru plățile cu cardul trebuie să existe o sumă pozitivă.',
                ]);
            }

            $cash = 0.0;
        } else {
            if ($methodChanged && ! array_key_exists('cash_amount', $data)) {
                $cash = null;
            }

            if ($methodChanged && ! array_key_exists('card_amount', $data)) {
                $card = null;
            }

            if ($cash === null || $card === null) {
                throw ValidationException::withMessages([
                    'cash_amount' => 'Trebuie să specifici sumele pentru cash și card când folosești ambele metode.',
                ]);
            }

            if ($cash <= 0 || $card <= 0) {
                throw ValidationException::withMessages([
                    'cash_amount' => 'Sumele pentru cash și card trebuie să fie pozitive.',
                ]);
            }
        }

        $total = $this->roundCurrency($cash + $card);

        if (abs($total - $amount) > 0.01) {
            if ($paymentMethod === 'cash') {
                $total = $cash;
            } elseif ($paymentMethod === 'card') {
                $total = $card;
            } else {
                throw ValidationException::withMessages([
                    'total_amount' => 'Suma totală trebuie să fie egală cu suma cash + card.',
                ]);
            }
        }

        return [
            'payment_method' => $paymentMethod,
            'cash_amount' => $this->roundCurrency($cash),
            'card_amount' => $this->roundCurrency($card),
            'total_amount' => $this->roundCurrency($total),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertValidAssociation(array &$payload, ?CarCashflow $existing = null): void
    {
        $direction = $payload['direction'] ?? $existing?->direction;
        $expenseType = $payload['expense_type'] ?? $existing?->expense_type;
        $carId = $payload['car_id'] ?? $existing?->car_id;

        if (! $direction) {
            return;
        }

        if ($direction === 'income') {
            if (! $carId) {
                throw ValidationException::withMessages([
                    'car_id' => 'Pentru încasări este obligatorie selectarea mașinii.',
                ]);
            }

            $payload['expense_type'] = null;

            return;
        }

        if ($direction !== 'expense') {
            return;
        }

        if (! $expenseType) {
            throw ValidationException::withMessages([
                'expense_type' => 'Tipul cheltuielii este obligatoriu.',
            ]);
        }

        if (! in_array($expenseType, self::EXPENSE_TYPES, true)) {
            throw ValidationException::withMessages([
                'expense_type' => 'Tip de cheltuială necunoscut.',
            ]);
        }

        if ($expenseType === 'car') {
            if (! $carId) {
                throw ValidationException::withMessages([
                    'car_id' => 'Selectați mașina pentru cheltuielile de tip „mașină”.',
                ]);
            }

            return;
        }

        $payload['car_id'] = null;
    }

    private function formatCarLabel(?int $carId): string
    {
        return $carId ? sprintf('mașina #%d', $carId) : 'fără mașină';
    }

    private function toFloat(mixed $value): float
    {
        return (float) round((float) $value, 2);
    }

    private function roundCurrency(float $value): float
    {
        return round($value, 2);
    }
}
