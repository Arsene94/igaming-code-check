<?php

namespace App\Models;

use App\Enums\ActivityType;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Activity extends Model
{
    use HasFactory;

    public const AMOUNT_PER_ACTIVITY = 25;

    public const DAILY_LIMIT_PER_CAR = 25;

    protected $table = 'dacars_activities';

    protected $fillable = [
        'car_id',
        'performed_at',
        'type',
        'created_by',
        'amount',
        'notes',
        'paid_at',
        'paid_by',
    ];

    protected $casts = [
        'performed_at' => 'date',
        'type' => ActivityType::class,
        'amount' => 'integer',
        'paid_at' => 'datetime',
    ];

    protected $attributes = [
        'amount' => self::AMOUNT_PER_ACTIVITY,
    ];

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    public function paidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
