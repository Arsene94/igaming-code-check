<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarTypeTranslation extends Model
{
    protected $table = 'dacars_car_types_translations';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;

    protected $fillable = ['lang_code','dacars_car_types_id','name'];

    public function type()
    {
        return $this->belongsTo(CarType::class, 'dacars_car_types_id');
    }
}
