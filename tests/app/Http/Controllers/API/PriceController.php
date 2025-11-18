<?php

namespace App\Http\Controllers\API;

use App\Models\Price;

class PriceController extends BaseCrudController
{
    protected string $model = Price::class;

    protected array $filterable = ['category_id'];

    protected array $with = ['category', 'priceCalendar'];

    protected array $allowedIncludes = ['category', 'priceCalendar'];

    protected array $rulesStore = [
        'category_id' => 'required|integer|exists:dacars_car_categories,id',
        'days'        => 'required|integer|min:1',
        'days_end'    => 'nullable|integer|min:1',
        'price'       => 'required|numeric|min:0',
    ];

    protected array $rulesUpdate = [
        'category_id' => 'sometimes|integer|exists:dacars_car_categories,id',
        'days'        => 'sometimes|integer|min:1',
        'days_end'    => 'nullable|integer|min:1',
        'price'       => 'sometimes|numeric|min:0',
    ];
}

