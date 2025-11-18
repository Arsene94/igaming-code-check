<?php

namespace App\Http\Controllers\API;

use App\Enums\WheelOfFortuneType;
use App\Models\WheelOfFortune;
use App\Models\WheelOfFortuneTranslation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WheelOfFortuneController extends BaseCrudController
{
    protected string $model = WheelOfFortune::class;

    protected ?string $translationModel = WheelOfFortuneTranslation::class;

    protected array $translationFillable = ['title', 'description'];

    protected string $translationForeignKey = 'dacars_wheel_of_fortunes_id';

    public function __construct()
    {
        $allowedTypes = implode(',', WheelOfFortuneType::values());

        $this->rulesStore = [
            'period_id' => 'required|integer|exists:dacars_wheel_of_fortune_periods,id',
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'color' => 'required|string|max:30',
            'probability' => 'required|numeric|min:0|max:100',
            'type' => "required|string|in:$allowedTypes",
            'amount' => 'nullable|numeric|gt:0',
        ];

        $this->rulesUpdate = [
            'period_id' => 'sometimes|integer|exists:dacars_wheel_of_fortune_periods,id',
            'title' => 'sometimes|string|max:255',
            'description' => 'sometimes|nullable|string',
            'color' => 'sometimes|string|max:30',
            'probability' => 'sometimes|numeric|min:0|max:100',
            'type' => "sometimes|string|in:$allowedTypes",
            'amount' => 'sometimes|numeric|gt:0',
        ];
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), $this->rulesStore);
        $validator->after(function ($validator) use ($request) {
            $type = $request->input('type');

            if ($this->requiresAmount($type) && ! $request->filled('amount')) {
                $validator->errors()->add(
                    'amount',
                    'Câmpul amount este obligatoriu pentru tipurile de premii care oferă reduceri sau zile gratuite.'
                );
            }
        });

        $validated = $validator->validate();

        $item = new $this->model;
        $item->fill($validated);
        $item->save();

        $this->cacheFlush();

        return response()->json($item, 201);
    }

    public function update(Request $request, int $id)
    {
        $item = ($this->model)::findOrFail($id);

        $validator = Validator::make($request->all(), $this->rulesUpdate);
        $validator->after(function ($validator) use ($request, $item) {
            $typeInput = $request->input('type');
            $finalType = $this->normalizeType($typeInput ?? $item->type);

            if (! $this->requiresAmount($finalType)) {
                return;
            }

            if ($request->has('amount')) {
                if (! $request->filled('amount')) {
                    $validator->errors()->add(
                        'amount',
                        'Câmpul amount este obligatoriu pentru tipurile de premii care oferă reduceri sau zile gratuite.'
                    );
                }

                return;
            }

            if (is_null($item->amount)) {
                $validator->errors()->add(
                    'amount',
                    'Câmpul amount este obligatoriu pentru tipurile de premii care oferă reduceri sau zile gratuite.'
                );
            }
        });

        $validated = $validator->validate();

        $item->fill($validated);
        $item->save();

        $this->cacheFlush();

        return response()->json($item);
    }

    private function requiresAmount(?string $type): bool
    {
        if (! $type) {
            return false;
        }

        return in_array($type, [
            WheelOfFortuneType::PERCENTAGE_DISCOUNT->value,
            WheelOfFortuneType::FIXED_DISCOUNT->value,
            WheelOfFortuneType::EXTRA_RENTAL_DAY->value,
        ], true);
    }

    private function normalizeType(WheelOfFortuneType|string|null $type): ?string
    {
        return $type instanceof WheelOfFortuneType ? $type->value : $type;
    }
}
