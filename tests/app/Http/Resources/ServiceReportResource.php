<?php

namespace App\Http\Resources;

class ServiceReportResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $servicedAt = $this->serviced_at;

        $arr = [
            'id' => $this->id,
            'car_id' => $this->car_id,
            'mechanic_name' => $this->mechanic_name,
            'serviced_at' => $servicedAt ? $servicedAt->toIso8601String() : null,
            'service_date' => $servicedAt ? $servicedAt->toDateString() : null,
            'service_time' => $servicedAt ? $servicedAt->format('H:i:s') : null,
            'odometer_km' => $this->odometer_km,
            'oil_type' => $this->oil_type,
            'work_performed' => $this->work_performed,
            'observations' => $this->observations,
            'created_at' => optional($this->created_at)->toISOString(),
            'updated_at' => optional($this->updated_at)->toISOString(),
        ];

        if ($this->relationLoaded('car')) {
            $arr['car'] = CarResource::make($this->car);
        }

        return $this->sparse($arr);
    }
}
