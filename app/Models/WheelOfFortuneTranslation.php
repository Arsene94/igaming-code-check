<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WheelOfFortuneTranslation extends Model
{
    protected $table = 'dacars_wheel_of_fortunes_translations';

    public $timestamps = false;

    protected $fillable = [
        'lang_code',
        'dacars_wheel_of_fortunes_id',
        'title',
        'description',
    ];
}
