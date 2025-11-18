<?php

namespace App\Http\Resources;

use App\Enums\ActivityType;
use Illuminate\Http\Resources\Json\JsonResource;

class ActivityResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @param  \Illuminate\Http\Request  $request
     */
    public function toArray($request): array
    {
        $type = $this->type;

        return [
            'id' => $this->id,
            'car_id' => $this->car_id,
            'car_plate' => $this->car?->license_plate,
            'performed_at' => optional($this->performed_at)->toDateString(),
            'type' => $type instanceof ActivityType ? $type->value : $type,
            'created_by' => $this->created_by,
            'created_by_name' => $this->whenLoaded('createdBy', fn () => $this->createdBy?->name),
            'amount' => (int) $this->amount,
            'notes' => $this->notes,
            'is_paid' => $this->paid_at !== null,
            'paid_at' => optional($this->paid_at)->toIso8601String(),
            'paid_by' => $this->paid_by,
            'paid_by_name' => $this->whenLoaded('paidBy', fn () => $this->paidBy?->name),
            'created_at' => optional($this->created_at)->toIso8601String(),
            'updated_at' => optional($this->updated_at)->toIso8601String(),
            'car' => $this->whenLoaded('car', fn () => CarResource::make($this->car)),
            'paid_by_user' => $this->whenLoaded('paidBy', fn () => UserResource::make($this->paidBy)),
            'created_by_user' => $this->whenLoaded('createdBy', fn () => UserResource::make($this->createdBy)),
        ];
    }
}
