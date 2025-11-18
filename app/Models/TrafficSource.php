<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TrafficSource extends Model
{
    protected $table = 'dacars_traffic_sources';

    protected $fillable = [
        'name',
        'channel',
        'campaign_id',
        'cost',
        'leads',
        'conversions',
        'start_date',
        'end_date',
    ];

    protected $casts = [
        'cost' => 'float',
        'leads' => 'int',
        'conversions' => 'int',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'traffic_source_id');
    }

    public function dailyPerformances(): HasMany
    {
        return $this->hasMany(TrafficDailyPerformance::class, 'traffic_source_id');
    }

    public function getCostPerLeadAttribute(): float
    {
        $leads = (int) ($this->leads ?? 0);

        if ($leads <= 0) {
            return 0.0;
        }

        return round((float) ($this->cost ?? 0) / $leads, 2);
    }
}
