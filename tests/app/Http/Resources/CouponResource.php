<?php

namespace App\Http\Resources;

class CouponResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        return $this->sparse([
            'id'                     => $this->id,
            'code'                   => $this->code,
            'type'                   => $this->type,
            'value'                  => (float) $this->value,
            'is_unlimited_expires'   => (bool) $this->is_unlimited_expires,
            'expires_at'             => optional($this->expires_at)->toISOString(),
            'is_unlimited'           => (bool) $this->is_unlimited,
            'limit'                  => (int) $this->limit,
            'used'                   => (int) $this->used,
            'limited_to_email'       => $this->limited_to_email,
            'is_date_valid'          => (bool) $this->is_date_valid,
            'valid_start_date'       => optional($this->valid_start_date)->toISOString(),
            'valid_end_date'         => optional($this->valid_end_date)->toISOString(),
            'created_at'             => optional($this->created_at)->toISOString(),
            'updated_at'             => optional($this->updated_at)->toISOString(),
        ]);
    }
}
