<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DynamicPrice extends Model
{
    protected $table = 'dacars_dynamic_price';

    protected $fillable = [
        'start_from',
        'end_to',
        'enabled',
        'author_id',
    ];

    protected $casts = [
        'start_from' => 'date',
        'end_to' => 'date',
    ];

    public function percentages(): HasMany
    {
        return $this->hasMany(DynamicPricePercentage::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

}
