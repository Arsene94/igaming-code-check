<?php

namespace App\Http\Resources;

class TranslationResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        return [
            'lang_code' => $this->lang_code,
            'data' => collect($this->getAttributes())->except(['lang_code','id'])->toArray(),
        ];
    }
}
