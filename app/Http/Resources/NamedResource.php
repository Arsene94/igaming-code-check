<?php

namespace App\Http\Resources;

class NamedResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        return $this->sparse([
            'id'     => $this->id,
            'name'   => $this->name,
            'status' => $this->status ?? null,
            'logo'   => $this->logo ?? null,
            'image'  => $this->image ?? null,
            'icon'   => $this->icon  ?? null,
        ]);
    }
}
