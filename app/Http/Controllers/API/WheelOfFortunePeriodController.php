<?php

namespace App\Http\Controllers\API;

use App\Models\WheelOfFortunePeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WheelOfFortunePeriodController extends BaseCrudController
{
    protected string $model = WheelOfFortunePeriod::class;

    protected array $with = ['wheelOfFortunes'];

    public function __construct()
    {
        $this->rulesStore = [
            'name' => 'required|string|max:255',
            'starts_at' => 'nullable|date',
            'ends_at' => 'nullable|date|after_or_equal:starts_at',
            'active' => 'sometimes|boolean',
            'active_months' => 'nullable|array',
            'active_months.*' => 'integer|between:1,12',
            'cooldown_minutes' => 'nullable|integer|min:0',
            'spin_cooldown_minutes' => 'nullable|integer|min:0',
        ];

        $this->rulesUpdate = [
            'name' => 'sometimes|string|max:255',
            'starts_at' => 'sometimes|nullable|date',
            'ends_at' => 'sometimes|nullable|date|after_or_equal:starts_at',
            'active' => 'sometimes|boolean',
            'active_months' => 'sometimes|nullable|array',
            'active_months.*' => 'integer|between:1,12',
            'cooldown_minutes' => 'sometimes|nullable|integer|min:0',
            'spin_cooldown_minutes' => 'sometimes|nullable|integer|min:0',
        ];
    }

    public function store(Request $r)
    {
        if ($this->rulesStore) {
            Validator::make($r->all(), $this->rulesStore)->validate();
        }

        $item = new $this->model;
        $item->fill($this->normalizeCooldownPayload($r->all()));
        $item->save();

        $this->cacheFlush();

        return $this->resource
            ? $this->resource::make($item)->response()->setStatusCode(201)
            : response()->json($item, 201);
    }

    public function update(Request $r, int $id)
    {
        if ($this->rulesUpdate) {
            Validator::make($r->all(), $this->rulesUpdate)->validate();
        }

        $item = ($this->model)::findOrFail($id);
        $item->fill($this->normalizeCooldownPayload($r->all()));
        $item->save();

        $this->cacheFlush();

        return $this->resource ? $this->resource::make($item) : response()->json($item);
    }

    protected function normalizeCooldownPayload(array $payload): array
    {
        $hasCooldown = array_key_exists('cooldown_minutes', $payload);
        $hasSpinCooldown = array_key_exists('spin_cooldown_minutes', $payload);

        if ($hasSpinCooldown && (! $hasCooldown || $payload['cooldown_minutes'] === null || $payload['cooldown_minutes'] === '')) {
            $payload['cooldown_minutes'] = $payload['spin_cooldown_minutes'];
        }

        unset($payload['spin_cooldown_minutes']);

        return $payload;
    }
}
