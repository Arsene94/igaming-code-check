<?php

namespace App\Http\Resources;

class ExpenseRecurrenceResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $arr = [
            'id' => $this->id,
            'type' => $this->type,
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'car_id' => $this->car_id,
            'day_of_month' => $this->day_of_month,
            'starts_on' => optional($this->starts_on)->toDateString(),
            'ends_on' => optional($this->ends_on)->toDateString(),
            'last_generated_period' => optional($this->last_generated_period)->toDateString(),
            'is_active' => (bool) $this->is_active,
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
        ];

        if ($this->relationLoaded('car')) {
            $arr['car'] = CarResource::make($this->car);
        }

        return $this->sparse($arr);
    }
}
