<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarColorTranslation extends Model
{
    protected $table = 'dacars_car_colors_translations';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;

    protected $fillable = ['lang_code','dacars_car_colors_id','name'];

    public function color()
    {
        return $this->belongsTo(CarColor::class, 'dacars_car_colors_id');
    }
}
