<?php

namespace App\Http\Resources;

class BlogCategoryResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'created_at' => optional($this->created_at)?->toIso8601String(),
            'updated_at' => optional($this->updated_at)?->toIso8601String(),
        ];

        if ($this->relationLoaded('translations')) {
            $data['translations'] = TranslationResource::collection($this->translations);
        }

        return $this->sparse($data);
    }
}
