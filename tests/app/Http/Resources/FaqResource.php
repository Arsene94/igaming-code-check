<?php

namespace App\Http\Resources;

class FaqResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $data = [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'question' => $this->question,
            'answer' => $this->answer,
            'status' => $this->status,
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
        ];

        if ($this->relationLoaded('translations')) {
            $data['translations'] = TranslationResource::collection($this->translations);
        }

        if ($this->relationLoaded('category')) {
            $data['category'] = FaqCategoryResource::make($this->category);
        }

        return $this->sparse($data);
    }
}
