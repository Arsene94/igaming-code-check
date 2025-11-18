<?php

namespace App\Http\Resources;

class ServiceResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $arr = [
            'id'          => $this->id,
            'name'        => $this->name,
            'description' => $this->description,
            'content'     => $this->content,
            'price'       => (float) $this->price,
            'image'       => $this->image,
            'logo'        => $this->logo,
            'status'      => $this->status,
            'created_at'  => optional($this->created_at)->toISOString(),
            'updated_at'  => optional($this->updated_at)->toISOString(),
        ];

        if ($this->relationLoaded('translations')) {
            $arr['translations'] = TranslationResource::collection($this->translations);
        }

        return $this->sparse($arr);
    }
}
