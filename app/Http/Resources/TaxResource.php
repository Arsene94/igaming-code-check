<?php

namespace App\Http\Resources;

class TaxResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $arr = [
            'id'         => $this->id,
            'name'       => $this->name,
            'percentage' => $this->percentage !== null ? (float) $this->percentage : null,
            'status'     => $this->status,
            'priority'   => (int) $this->priority,
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
        ];

        if ($this->relationLoaded('translations')) {
            $arr['translations'] = TranslationResource::collection($this->translations);
        }

        return $this->sparse($arr);
    }
}
