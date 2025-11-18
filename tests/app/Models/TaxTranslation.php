<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TaxTranslation extends Model
{
    protected $table = 'dacars_taxes_translations';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;

    protected $fillable = ['lang_code', 'dacars_taxes_id', 'name'];

    public function tax()
    {
        return $this->belongsTo(Tax::class, 'dacars_taxes_id');
    }
}
