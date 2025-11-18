<?php

namespace App\Http\Resources;

class CarCashflowResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $arr = [
            'id' => $this->id,
            'car_id' => $this->car_id,
            'direction' => $this->direction,
            'expense_type' => $this->expense_type,
            'description' => $this->description,
            'payment_method' => $this->payment_method,
            'cash_amount' => (float) $this->cash_amount,
            'card_amount' => (float) $this->card_amount,
            'total_amount' => (float) $this->total_amount,
            'occurred_on' => optional($this->occurred_on)->toDateTimeString(),
            'created_by' => $this->created_by,
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
        ];

        if ($this->relationLoaded('car')) {
            $arr['car'] = CarResource::make($this->car);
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
