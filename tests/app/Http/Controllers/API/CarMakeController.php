<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\NamedResource;
use App\Models\CarMake;
use App\Models\CarMakeTranslation;

class CarMakeController extends BaseCrudController
{
    protected string $model = CarMake::class;
    protected array  $filterable = ['name_like','status'];
    protected ?string $resource = NamedResource::class;
    protected string $cacheTag = 'carmakes';

    // Translations (opțional; setează doar dacă ai tabelele de traduceri)
    protected ?string $translationModel = CarMakeTranslation::class;
    protected array   $translationFillable = ['name'];
    protected string  $translationForeignKey = 'dacars_car_makes_id';
}
