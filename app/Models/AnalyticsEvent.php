<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @mixin Builder
 */
class AnalyticsEvent extends Model
{
    use HasFactory;

    protected $table = 'dacars_analytics_events';

    protected $fillable = [
        'visitor_uuid',
        'session_uuid',
        'event_type',
        'page_url',
        'referrer_url',
        'user_agent',
        'ip_address',
        'country',
        'metadata',
        'device',
        'occurred_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'device' => 'array',
        'occurred_at' => 'datetime',
    ];

    public function scopeBetween(Builder $query, Carbon $from, Carbon $to): Builder
    {
        return $query->whereBetween('occurred_at', [$from, $to]);
    }
}
