<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ServiceReport extends Model
{
    protected $table = 'dacars_service_reports';

    protected $fillable = [
        'car_id',
        'mechanic_name',
        'serviced_at',
        'odometer_km',
        'oil_type',
        'work_performed',
        'observations',
    ];

    protected $casts = [
        'serviced_at' => 'datetime',
        'odometer_km' => 'integer',
    ];

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class, 'car_id');
    }
}
