<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\API\BaseCrudController;
use App\Http\Resources\DynamicPriceResource;
use App\Models\DynamicPrice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class DynamicPriceController extends BaseCrudController
{
    protected string $model = DynamicPrice::class;
    protected array $with = ['percentages'];
    protected array $allowedIncludes = ['percentages'];
    protected array $filterable = ['enabled'];
    protected ?string $resource = DynamicPriceResource::class;
    protected string $cacheTag = 'dynamicprices';

    protected array $rulesStore = [
        'start_from' => 'required|date',
        'end_to' => 'required|date|after_or_equal:start_from',
        'enabled' => 'nullable|boolean',
        'percentages' => 'array',
        'percentages.*.percentage_start' => 'required|integer|min:0',
        'percentages.*.percentage_end' => 'nullable|integer|min:0',
        'percentages.*.percentage_amount' => 'required|numeric',
    ];

    protected array $rulesUpdate = [
        'start_from' => 'sometimes|date',
        'end_to' => 'sometimes|date|after_or_equal:start_from',
        'enabled' => 'nullable|boolean',
        'percentages' => 'array',
        'percentages.*.percentage_start' => 'required|integer|min:0',
        'percentages.*.percentage_end' => 'nullable|integer|min:0',
        'percentages.*.percentage_amount' => 'required|numeric',
    ];

    public function store(Request $r)
    {
        if ($this->rulesStore) Validator::make($r->all(), $this->rulesStore)->validate();
//        $this->authorize('create', $this->model);

        $data = $r->only(['start_from','end_to','enabled']);
        if ($r->user()) {
            $data['author_id'] = $r->user()->id;
        }

        $item = new $this->model();
        $item->fill($data);
        $item->save();

        if ($percentages = $r->input('percentages', [])) {
            $item->percentages()->createMany($percentages);
        }

        $item->load('percentages');

        $this->cacheFlush();

        return $this->resource
            ? $this->resource::make($item)->response()->setStatusCode(201)
            : response()->json($item, 201);
    }

    public function update(Request $r, int $id)
    {
        if ($this->rulesUpdate) Validator::make($r->all(), $this->rulesUpdate)->validate();

        $item = ($this->model)::findOrFail($id);
//        $this->authorize('update', $item);

        $data = $r->only(['start_from','end_to','enabled']);
        if ($r->user()) {
            $data['author_id'] = $r->user()->id;
        }
        $item->fill($data);
        $item->save();

        if ($r->has('percentages')) {
            $item->percentages()->delete();
            $item->percentages()->createMany($r->input('percentages', []));
        }

        $item->load('percentages');

        $this->cacheFlush();

        return $this->resource ? $this->resource::make($item) : response()->json($item);
    }
}
