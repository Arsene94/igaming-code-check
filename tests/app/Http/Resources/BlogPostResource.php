<?php

namespace App\Http\Resources;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class BlogPostResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $data = [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->excerpt,
            'image' => $this->formatImageUrl($this->image),
            'content' => $this->content,
            'status' => $this->status,
            'published_at' => optional($this->published_at)?->toIso8601String(),
            'meta_title' => $this->meta_title,
            'meta_description' => $this->meta_description,
            'og_type' => $this->og_type,
            'og_title' => $this->og_title,
            'og_description' => $this->og_description,
            'og_image' => $this->formatImageUrl($this->og_image),
            'og_url' => $this->og_url,
            'twitter_card' => $this->twitter_card,
            'twitter_title' => $this->twitter_title,
            'twitter_description' => $this->twitter_description,
            'twitter_image' => $this->formatImageUrl($this->twitter_image),
            'category' => BlogCategoryResource::make($this->whenLoaded('category')),
            'tags' => BlogTagResource::collection($this->whenLoaded('tags')),
            'offers' => OfferResource::collection($this->whenLoaded('offers')),
            'faqs' => FaqResource::collection($this->whenLoaded('faqs')),
            'author' => $this->whenLoaded('author', function () {
                return [
                    'id' => $this->author->id,
                    'first_name' => $this->author->first_name,
                    'last_name' => $this->author->last_name,
                    'email' => $this->author->email,
                ];
            }),
            'created_at' => optional($this->created_at)?->toIso8601String(),
            'updated_at' => optional($this->updated_at)?->toIso8601String(),
        ];

        if ($this->relationLoaded('translations')) {
            $data['translations'] = TranslationResource::collection($this->translations);
        }

        return $this->sparse($data);
    }

    private function formatImageUrl(?string $value): ?string
    {
        if (! $value) {
            return null;
        }

        if (Str::startsWith($value, ['http://', 'https://', '//'])) {
            return $value;
        }

        if (Str::startsWith($value, '/')) {
            return url($value);
        }

        if (Str::startsWith($value, 'storage/')) {
            return url('/'.ltrim($value, '/'));
        }

        return Storage::disk('public')->url($value);
    }
}
