<?php

namespace App\Http\Controllers\API;

use App\Models\WheelOfFortunePrize;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class WheelOfFortunePrizeController extends BaseCrudController
{
    protected string $model = WheelOfFortunePrize::class;

    protected array $with = ['wheelOfFortune'];

    public function __construct()
    {
        $this->rulesStore = [
            'wheel_of_fortune_id' => 'required|integer|exists:dacars_wheel_of_fortunes,id',
            'name'                => 'required|string|max:255',
            'phone'               => 'required|string|max:50',
            'ip_address'          => 'nullable|ip',
        ];

        $this->rulesUpdate = [
            'wheel_of_fortune_id' => 'sometimes|integer|exists:dacars_wheel_of_fortunes,id',
            'name'                => 'sometimes|string|max:255',
            'phone'               => 'sometimes|string|max:50',
            'ip_address'          => 'sometimes|ip',
        ];
    }

    public function store(Request $request)
    {
        if ($this->rulesStore) {
            Validator::make($request->all(), $this->rulesStore)->validate();
        }

        $payload = $request->all();
        $payload['ip_address'] = $payload['ip_address'] ?? $request->ip();

        $prize = new $this->model();
        $prize->fill($payload);
        $prize->save();

        $prize->loadMissing($this->with);

        $this->cacheFlush();

        return response()->json($prize, 201);
    }
}
