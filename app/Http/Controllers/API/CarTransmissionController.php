<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\NamedResource;
use App\Models\CarTransmission;
use App\Models\CarTransmissionTranslation;

class CarTransmissionController extends BaseCrudController
{
    protected string $model = CarTransmission::class;
    protected array $with = ['translations'];
    protected array $filterable = ['status','name_like'];
    protected ?string $resource = NamedResource::class;
    protected string $cacheTag = 'cartransmissions';
    protected array $rulesStore = [
        'name'   => 'required|string|max:255',
        'icon'   => 'nullable|string',
        'status' => 'nullable|in:published,pending,unavailable',
    ];

    protected ?string $translationModel   = CarTransmissionTranslation::class;
    protected array   $translationFillable = ['name'];
    protected string  $translationForeignKey = 'dacars_car_transmissions_id';
}
