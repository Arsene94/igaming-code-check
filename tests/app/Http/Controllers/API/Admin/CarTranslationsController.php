<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseCrudController;
use App\Models\Car;
use App\Models\CarTranslation;

class CarTranslationsController extends BaseCrudController
{
    protected string $model = Car::class;
    protected ?string $translationModel = CarTranslation::class;
    protected array $translationFillable = ['name','description','content'];
    protected string $translationForeignKey = 'dacars_cars_id';
    protected string $cacheTag = 'cartranslations';

    // Dezactivăm CRUD de bază aici (nu avem nevoie). Folosești doar:
    // GET /cars/{id}/translations
    // PUT /cars/{id}/translations/{lang}
    // DELETE /cars/{id}/translations/{lang}
}
