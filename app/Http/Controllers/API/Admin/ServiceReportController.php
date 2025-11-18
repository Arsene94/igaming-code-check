<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseCrudController;
use App\Http\Resources\ServiceReportResource;
use App\Models\ServiceReport;

class ServiceReportController extends BaseCrudController
{
    protected string $model = ServiceReport::class;

    protected array $with = ['car'];

    protected array $allowedIncludes = ['car'];

    protected array $filterable = ['car_id', 'mechanic_name_like'];

    protected ?string $resource = ServiceReportResource::class;

    protected string $cacheTag = 'service_reports';

    protected array $rulesStore = [
        'mechanic_name' => 'required|string|max:255',
        'car_id' => 'nullable|exists:dacars_cars,id',
        'serviced_at' => 'required|date',
        'odometer_km' => 'nullable|integer|min:0',
        'oil_type' => 'nullable|string|max:120',
        'work_performed' => 'nullable|string',
        'observations' => 'nullable|string',
    ];

    protected array $rulesUpdate = [
        'mechanic_name' => 'sometimes|string|max:255',
        'car_id' => 'sometimes|nullable|exists:dacars_cars,id',
        'serviced_at' => 'sometimes|date',
        'odometer_km' => 'sometimes|nullable|integer|min:0',
        'oil_type' => 'sometimes|nullable|string|max:120',
        'work_performed' => 'sometimes|nullable|string',
        'observations' => 'sometimes|nullable|string',
    ];
}
