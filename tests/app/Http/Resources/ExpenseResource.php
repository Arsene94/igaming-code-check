<?php

namespace App\Http\Resources;

class ExpenseResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $arr = [
            'id' => $this->id,
            'type' => $this->type,
            'description' => $this->description,
            'amount' => (float) $this->amount,
            'car_id' => $this->car_id,
            'spent_at' => optional($this->spent_at)->toDateString(),
            'is_recurring' => (bool) $this->is_recurring,
            'created_by' => $this->created_by,
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
        ];

        if ($this->relationLoaded('car')) {
            $arr['car'] = CarResource::make($this->car);
        }

        if ($this->relationLoaded('recurrence') && $this->recurrence) {
            $arr['recurrence'] = ExpenseRecurrenceResource::make($this->recurrence);
        }

        if ($this->relationLoaded('createdBy') && $this->createdBy) {
            $arr['created_by_user'] = [
                'id' => $this->createdBy->id,
                'first_name' => $this->createdBy->first_name,
                'last_name' => $this->createdBy->last_name,
                'email' => $this->createdBy->email,
                'username' => $this->createdBy->username,
            ];
        }

        return $this->sparse($arr);
    }
}
