<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarTransmissionTranslation extends Model
{
    protected $table = 'dacars_car_transmissions_translations';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;

    protected $fillable = ['lang_code','dacars_car_transmissions_id','name'];

    public function transmission()
    {
        return $this->belongsTo(CarTransmission::class, 'dacars_car_transmissions_id');
    }
}
