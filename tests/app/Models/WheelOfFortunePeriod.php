<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WheelOfFortunePeriod extends Model
{
    protected $table = 'dacars_wheel_of_fortune_periods';

    protected $fillable = [
        'name',
        'starts_at',
        'ends_at',
        'active',
        'active_months',
        'cooldown_minutes',
        'spin_cooldown_minutes',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'active' => 'boolean',
        'active_months' => 'array',
        'cooldown_minutes' => 'integer',
    ];

    protected $appends = ['spin_cooldown_minutes'];

    public function wheelOfFortunes(): HasMany
    {
        return $this->hasMany(WheelOfFortune::class, 'period_id');
    }

    public function setCooldownMinutesAttribute($value): void
    {
        $this->attributes['cooldown_minutes'] = $this->normalizeCooldownValue($value);
    }

    public function setSpinCooldownMinutesAttribute($value): void
    {
        $this->attributes['cooldown_minutes'] = $this->normalizeCooldownValue($value);
    }

    public function getSpinCooldownMinutesAttribute(): ?int
    {
        return $this->attributes['cooldown_minutes'] ?? null;
    }

    protected function normalizeCooldownValue($value): ?int
    {
        if ($value === '' || $value === null) {
            return null;
        }

        return (int) $value;
    }
}
