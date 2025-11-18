<?php

namespace App\Http\Resources;

class OfferResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $data = [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'description' => $this->description,
            'discount_label' => $this->discount_label,
            'offer_type' => $this->offer_type,
            'offer_value' => $this->offer_value,
            'benefits' => array_values($this->benefits ?? $this->features ?? []),
            'features' => array_values($this->features ?? []),
            'icon' => $this->icon,
            'background_class' => $this->background_class,
            'text_class' => $this->text_class,
            'primary_cta_label' => $this->primary_cta_label,
            'primary_cta_url' => $this->primary_cta_url,
            'status' => $this->status,
            'show_on_site' => (bool) $this->show_on_site,
            'starts_at' => optional($this->starts_at)?->toIso8601String(),
            'ends_at' => optional($this->ends_at)?->toIso8601String(),
            'created_at' => optional($this->created_at)?->toIso8601String(),
            'updated_at' => optional($this->updated_at)?->toIso8601String(),
            'author' => $this->whenLoaded('author', fn () => UserResource::make($this->author)),
        ];

        if ($this->relationLoaded('translations')) {
            $data['translations'] = TranslationResource::collection($this->translations);
        }

        return $this->sparse($data);
    }
}
