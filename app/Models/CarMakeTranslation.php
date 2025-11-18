<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarMakeTranslation extends Model
{
    protected $table = 'dacars_car_makes_translations';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;

    protected $fillable = ['lang_code', 'dacars_car_makes_id', 'name'];

    public function make()
    {
        return $this->belongsTo(CarMake::class, 'dacars_car_makes_id');
    }
}
