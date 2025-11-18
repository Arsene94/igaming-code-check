<?php

namespace App\Http\Resources;

class FaqCategoryResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $data = [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'order' => (int) $this->order,
            'status' => $this->status,
            'show_on_site' => (bool) $this->show_on_site,
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
        ];

        if ($this->relationLoaded('translations')) {
            $data['translations'] = TranslationResource::collection($this->translations);
        }

        if ($this->relationLoaded('faqs')) {
            $data['faqs'] = FaqResource::collection($this->faqs);
        }

        return $this->sparse($data);
    }
}
