<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TrafficDailyPerformance extends Model
{
    protected $table = 'dacars_traffic_daily_performance';

    protected $fillable = [
        'traffic_source_id',
        'date',
        'spend',
        'conversions',
        'cpl',
        'metadata',
    ];

    protected $casts = [
        'traffic_source_id' => 'int',
        'date' => 'date',
        'spend' => 'float',
        'conversions' => 'int',
        'cpl' => 'float',
        'metadata' => 'array',
    ];

    public function trafficSource(): BelongsTo
    {
        return $this->belongsTo(TrafficSource::class, 'traffic_source_id');
    }
}
