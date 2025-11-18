<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarCashflow extends Model
{
    protected $table = 'dacars_car_cashflows';

    protected $fillable = [
        'car_id',
        'direction',
        'expense_type',
        'description',
        'payment_method',
        'cash_amount',
        'card_amount',
        'total_amount',
        'occurred_on',
        'created_by',
    ];

    protected $casts = [
        'cash_amount' => 'decimal:2',
        'card_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'occurred_on' => 'datetime',
    ];

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
