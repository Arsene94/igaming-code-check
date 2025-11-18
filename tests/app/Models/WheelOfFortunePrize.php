<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WheelOfFortunePrize extends Model
{
    protected $table = 'dacars_wheel_of_fortune_prizes';

    protected $fillable = [
        'wheel_of_fortune_id',
        'name',
        'phone',
        'ip_address',
    ];

    protected $casts = [
        'wheel_of_fortune_id' => 'integer',
    ];

    public function wheelOfFortune(): BelongsTo
    {
        return $this->belongsTo(WheelOfFortune::class);
    }
}
