<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\TaxResource;
use App\Models\Tax;
use App\Models\TaxTranslation;

class TaxController extends BaseCrudController
{
    protected string $model = Tax::class;
    protected array $with = ['translations'];
    protected array $filterable = ['status','name_like'];
    protected ?string $resource = TaxResource::class;

    protected array $rulesStore = [
        'name'       => 'required|string|max:120',
        'percentage' => 'nullable|numeric|min:0|max:100',
        'status'     => 'nullable|in:published,pending,unavailable',
        'priority'   => 'nullable|integer|min:1|max:10000',
    ];

    protected ?string $translationModel   = TaxTranslation::class;
    protected array   $translationFillable = ['name'];
    protected string  $translationForeignKey = 'dacars_taxes_id';
}
