<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OfferTranslation extends Model
{
    protected $table = 'dacars_offers_translations';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = [
        'lang_code',
        'dacars_offers_id',
        'title',
        'description',
        'discount_label',
        'primary_cta_label',
    ];

    public function offer()
    {
        return $this->belongsTo(Offer::class, 'dacars_offers_id');
    }
}
