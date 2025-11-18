<?php

namespace App\Http\Resources;

class DynamicPriceResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $arr = [
            'id' => $this->id,
            'start_from' => optional($this->start_from)->toDateString(),
            'end_to' => optional($this->end_to)->toDateString(),
            'enabled' => (bool) $this->enabled,
            'author_id' => $this->author_id,
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
        ];

        if ($this->relationLoaded('percentages')) {
            $arr['percentages'] = $this->percentages->map(function ($p) {
                return [
                    'id' => $p->id,
                    'dynamic_price_id' => $p->dynamic_price_id,
                    'percentage_start' => $p->percentage_start,
                    'percentage_end' => $p->percentage_end,
                    'percentage_amount' => $p->percentage_amount,
                ];
            });
        }

        return $this->sparse($arr);
    }
}
