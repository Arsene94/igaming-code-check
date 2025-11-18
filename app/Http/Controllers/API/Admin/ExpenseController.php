<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseCrudController;
use App\Http\Resources\ExpenseResource;
use App\Models\Expense;
use App\Services\ExpenseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ExpenseController extends BaseCrudController
{
    protected string $model = Expense::class;

    protected array $with = ['car', 'recurrence'];

    protected array $allowedIncludes = ['car', 'recurrence', 'recurrence.car', 'createdBy'];

    protected array $filterable = ['type', 'car_id', 'is_recurring', 'created_by'];

    protected ?string $resource = ExpenseResource::class;

    protected string $cacheTag = 'expenses';

    public function __construct(private ExpenseService $expenseService) {}

    protected function storeRules(): array
    {
        return [
            'type' => ['required', 'string', Rule::in(ExpenseService::ALLOWED_TYPES)],
            'description' => ['nullable', 'string'],
            'amount' => ['required', 'numeric', 'min:0'],
            'spent_at' => ['required', 'date'],
            'car_id' => ['nullable', 'exists:dacars_cars,id'],
            'is_recurring' => ['sometimes', 'boolean'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:spent_at'],
        ];
    }

    protected function updateRules(): array
    {
        return [
            'type' => ['sometimes', 'string', Rule::in(ExpenseService::ALLOWED_TYPES)],
            'description' => ['sometimes', 'nullable', 'string'],
            'amount' => ['sometimes', 'numeric', 'min:0'],
            'spent_at' => ['sometimes', 'date'],
            'car_id' => ['sometimes', 'nullable', 'exists:dacars_cars,id'],
            'ends_on' => ['sometimes', 'nullable', 'date', 'after_or_equal:spent_at'],
        ];
    }

    public function index(Request $request, ?string $lang = null)
    {
        if ($this->expenseService->generateMissingOccurrences()) {
            $this->cacheFlush();
        }

        return parent::index($request, $lang);
    }

    public function store(Request $request)
    {
        $data = Validator::make($request->all(), $this->storeRules())->validate();

        $expense = $this->expenseService->create($data);
        $this->cacheFlush();

        return ExpenseResource::make($expense)->response()->setStatusCode(201);
    }

    public function update(Request $request, int $id)
    {
        $data = Validator::make($request->all(), $this->updateRules())->validate();

        $expense = Expense::findOrFail($id);
        $expense = $this->expenseService->update($expense, $data);

        $this->cacheFlush();

        return ExpenseResource::make($expense);
    }

    public function destroy(int $id)
    {
        $expense = Expense::findOrFail($id);
        $this->expenseService->delete($expense);
        $this->cacheFlush();

        return response()->json(['deleted' => true]);
    }
}
