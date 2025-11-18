<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    protected $table = 'dacars_expenses';

    protected $fillable = [
        'recurrence_id',
        'car_id',
        'type',
        'description',
        'amount',
        'spent_at',
        'is_recurring',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'is_recurring' => 'boolean',
        'spent_at' => 'date',
    ];

    public function recurrence(): BelongsTo
    {
        return $this->belongsTo(ExpenseRecurrence::class, 'recurrence_id');
    }

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
