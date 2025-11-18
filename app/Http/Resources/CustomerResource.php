<?php

namespace App\Http\Resources;

use App\Models\Customer;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Customer */
class CustomerResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'email'       => $this->email,
            'avatar'      => $this->avatar,
            'phone'       => $this->phone,
            'dob'         => optional($this->dob)?->toDateString(),
            'status'      => $this->status,
            'confirmed_at'=> optional($this->confirmed_at)?->toIso8601String(),
            'created_at'  => optional($this->created_at)?->toIso8601String(),
            'updated_at'  => optional($this->updated_at)?->toIso8601String(),
        ];
    }
}
