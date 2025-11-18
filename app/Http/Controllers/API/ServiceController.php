<?php

namespace App\Http\Controllers\API;

use App\Http\Resources\ServiceResource;
use App\Models\Service;
use App\Models\ServiceTranslation;

class ServiceController extends BaseCrudController
{
    protected string $model = Service::class;
    protected array $with = ['translations'];
    protected array $filterable = ['status','name_like'];
    protected ?string $resource = ServiceResource::class;
    protected string $cacheTag = 'services';

    protected array $rulesStore = [
        'name'        => 'required|string|max:255',
        'description' => 'nullable|string',
        'content'     => 'nullable|string',
        'price'       => 'nullable|numeric|min:0',
        'image'       => 'nullable|string',
        'logo'        => 'nullable|string',
        'status'      => 'nullable|in:published,pending,unavailable',
    ];

    protected ?string $translationModel   = ServiceTranslation::class;
    protected array   $translationFillable = ['name','description','content'];
    protected string  $translationForeignKey = 'dacars_services_id';
}
