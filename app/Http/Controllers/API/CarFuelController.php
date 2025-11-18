<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\NamedResource;
use App\Models\CarFuel;
use App\Models\CarFuelTranslation;

class CarFuelController extends BaseCrudController
{
    protected string $model = CarFuel::class;
    protected array $with = ['translations'];
    protected array $filterable = ['status','name_like'];
    protected ?string $resource = NamedResource::class;
    protected string $cacheTag = 'carfuels';

    protected array $rulesStore = [
        'name'   => 'required|string|max:255',
        'icon'   => 'nullable|string',
        'status' => 'nullable|in:published,pending,unavailable',
    ];

    protected ?string $translationModel   = CarFuelTranslation::class;
    protected array   $translationFillable = ['name'];
    protected string  $translationForeignKey = 'dacars_car_fuels_id';
}
