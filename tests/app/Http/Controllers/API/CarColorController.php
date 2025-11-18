<?php

namespace App\Http\Controllers\API;

use App\Models\CarColor;
use App\Models\CarColorTranslation;

class CarColorController extends BaseCrudController
{
    protected string $model = CarColor::class;
    protected array $with = ['translations'];
    protected array $filterable = ['status','name_like'];
    protected string $cacheTag = 'carcolors';

    protected array $rulesStore = [
        'name'   => 'required|string|max:120',
        'status' => 'nullable|in:published,pending,unavailable',
    ];

    protected ?string $translationModel   = CarColorTranslation::class;
    protected array   $translationFillable = ['name'];
    protected string  $translationForeignKey = 'dacars_car_colors_id';
}
