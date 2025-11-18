<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarTranslation extends Model
{
    protected $table = 'dacars_cars_translations';
    public $timestamps = false;
    public $incrementing = false;
    protected $primaryKey = null;

    protected $fillable = ['lang_code','dacars_cars_id','name','description','content'];

    public function car()
    {
        return $this->belongsTo(Car::class, 'dacars_cars_id');
    }
}
