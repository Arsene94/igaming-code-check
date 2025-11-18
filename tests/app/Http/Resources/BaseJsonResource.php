<?php

namespace App\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

abstract class BaseJsonResource extends JsonResource
{
    protected function sparse(array $data): array
    {
        $fields = request()->query('fields');
        if (! $fields) return $data;

        $allow = array_map('trim', explode(',', $fields));
        return array_intersect_key($data, array_flip($allow));
    }
}
