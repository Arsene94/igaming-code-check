<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\NamedResource;
use App\Models\CarType;
use App\Models\CarTypeTranslation;

class CarTypeController extends BaseCrudController
{
    protected string $model = CarType::class;
    protected array  $filterable = ['name_like','status'];
    protected ?string $resource = NamedResource::class;
    protected string $cacheTag = 'cartypes';

    protected ?string $translationModel = CarTypeTranslation::class;
    protected array   $translationFillable = ['name'];
    protected string  $translationForeignKey = 'dacars_car_types_id';
}
