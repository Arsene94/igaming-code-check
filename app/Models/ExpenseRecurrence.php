<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ExpenseRecurrence extends Model
{
    protected $table = 'dacars_expense_recurrences';

    protected $fillable = [
        'type',
        'description',
        'amount',
        'car_id',
        'day_of_month',
        'starts_on',
        'ends_on',
        'last_generated_period',
        'is_active',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'day_of_month' => 'integer',
        'starts_on' => 'date',
        'ends_on' => 'date',
        'last_generated_period' => 'date',
        'is_active' => 'boolean',
    ];

    public function car(): BelongsTo
    {
        return $this->belongsTo(Car::class, 'car_id');
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class, 'recurrence_id');
    }
}
