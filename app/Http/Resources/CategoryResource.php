<?php

namespace App\Http\Resources;

class CategoryResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $arr = [
            'id'          => $this->id,
            'parent_id'   => $this->parent_id,
            'name'        => $this->name,
            'description' => $this->description,
            'status'      => $this->status,
            'icon'        => $this->icon,
            'order'       => (int) $this->order,
            'is_featured' => (bool) $this->is_featured,
            'is_default'  => (bool) $this->is_default,
            'created_at'  => optional($this->created_at)->toISOString(),
            'updated_at'  => optional($this->updated_at)->toISOString(),
        ];

        if ($this->relationLoaded('translations')) {
            $arr['translations'] = TranslationResource::collection($this->translations);
        }

        return $this->sparse($arr);
    }
}
