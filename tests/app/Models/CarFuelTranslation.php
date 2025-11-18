<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarFuelTranslation extends Model
{
    protected $table = 'dacars_car_fuels_translations';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;

    protected $fillable = ['lang_code','dacars_car_fuels_id','name'];

    public function fuel()
    {
        return $this->belongsTo(CarFuel::class, 'dacars_car_fuels_id');
    }
}
