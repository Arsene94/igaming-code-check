<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseCrudController;
use App\Http\Resources\CarCashflowResource;
use App\Models\CarCashflow;
use App\Services\CarCashflowService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class CarCashflowController extends BaseCrudController
{
    protected string $model = CarCashflow::class;

    protected array $with = ['car', 'createdBy'];

    protected array $allowedIncludes = ['car', 'createdBy'];

    protected array $filterable = ['car_id', 'direction', 'expense_type', 'payment_method', 'created_by'];

    protected ?string $resource = CarCashflowResource::class;

    protected string $cacheTag = 'car_cashflows';

    public function __construct(private readonly CarCashflowService $cashflowService) {}

    protected function storeRules(): array
    {
        return [
            'car_id' => ['nullable', 'exists:dacars_cars,id'],
            'direction' => ['required', Rule::in(CarCashflowService::DIRECTIONS)],
            'expense_type' => ['required_if:direction,expense', Rule::in(CarCashflowService::EXPENSE_TYPES)],
            'description' => ['nullable', 'string'],
            'payment_method' => ['required', Rule::in(CarCashflowService::PAYMENT_METHODS)],
            'total_amount' => ['required', 'numeric', 'min:0'],
            'amount' => ['sometimes', 'numeric', 'min:0'],
            'cash_amount' => ['sometimes', 'numeric', 'min:0'],
            'card_amount' => ['sometimes', 'numeric', 'min:0'],
            'occurred_on' => ['required', 'date', 'date_format:Y-m-d H:i:s'],
            'created_by' => ['sometimes', 'nullable', 'exists:users,id'],
        ];
    }

    protected function updateRules(): array
    {
        return [
            'car_id' => ['sometimes', 'nullable', 'exists:dacars_cars,id'],
            'direction' => ['sometimes', Rule::in(CarCashflowService::DIRECTIONS)],
            'expense_type' => ['sometimes', 'nullable', Rule::in(CarCashflowService::EXPENSE_TYPES)],
            'description' => ['sometimes', 'nullable', 'string'],
            'payment_method' => ['sometimes', Rule::in(CarCashflowService::PAYMENT_METHODS)],
            'total_amount' => ['sometimes', 'numeric', 'min:0'],
            'amount' => ['sometimes', 'numeric', 'min:0'],
            'cash_amount' => ['sometimes', 'numeric', 'min:0'],
            'card_amount' => ['sometimes', 'numeric', 'min:0'],
            'occurred_on' => ['sometimes', 'date', 'date_format:Y-m-d H:i:s'],
            'created_by' => ['sometimes', 'nullable', 'exists:users,id'],
        ];
    }

    protected function applyFilters(Builder $query, Request $request): Builder
    {
        $filters = Validator::make($request->query(), [
            'occurred_on_date' => ['nullable', 'date_format:Y-m-d'],
            'occurred_on_month' => ['nullable', 'date_format:Y-m'],
            'created_date' => ['nullable', 'date_format:Y-m-d'],
            'created_month' => ['nullable', 'date_format:Y-m'],
        ])->validate();

        $query = parent::applyFilters($query, $request);

        if (! empty($filters['occurred_on_date'])) {
            $query->whereDate('occurred_on', $filters['occurred_on_date']);
        }

        if (! empty($filters['occurred_on_month'])) {
            [$year, $month] = array_pad(explode('-', $filters['occurred_on_month'], 2), 2, null);

            if ($year && $month) {
                $query->whereYear('occurred_on', (int) $year)->whereMonth('occurred_on', (int) $month);
            }
        }

        if (! empty($filters['created_date'])) {
            $query->whereDate('created_at', $filters['created_date']);
        }

        if (! empty($filters['created_month'])) {
            [$year, $month] = array_pad(explode('-', $filters['created_month'], 2), 2, null);

            if ($year && $month) {
                $query->whereYear('created_at', (int) $year)->whereMonth('created_at', (int) $month);
            }
        }

        return $query;
    }

    public function store(Request $request)
    {
        $data = Validator::make($request->all(), $this->storeRules())->validate();
        $data['created_by'] = $request->user()?->getKey();

        $cashflow = $this->cashflowService->create($data);
        $this->cacheFlush();

        return CarCashflowResource::make($cashflow)->response()->setStatusCode(201);
    }

    public function update(Request $request, int $id)
    {
        $cashflow = CarCashflow::findOrFail($id);
        $data = Validator::make($request->all(), $this->updateRules())->validate();

        $cashflow = $this->cashflowService->update($cashflow, $data);
        $this->cacheFlush();

        return CarCashflowResource::make($cashflow);
    }

    public function destroy(int $id)
    {
        $cashflow = CarCashflow::findOrFail($id);
        $this->cashflowService->delete($cashflow);
        $this->cacheFlush();

        return response()->json(['deleted' => true]);
    }
}
