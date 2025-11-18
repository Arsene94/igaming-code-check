<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DynamicPricePercentage extends Model
{
    protected $table = 'dacars_dynamic_price_percentage';

    protected $fillable = [
        'dynamic_price_id',
        'percentage_start',
        'percentage_end',
        'percentage_amount',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(DynamicPrice::class, 'dynamic_price_id');
    }

}
