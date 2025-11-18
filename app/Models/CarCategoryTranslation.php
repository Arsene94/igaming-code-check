<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CarCategoryTranslation extends Model
{
    protected $table = 'dacars_car_categories_translations';

    // tabelul nu are increment, folosește PK compus
    public $incrementing = false;
    protected $primaryKey = null;
    public $timestamps = false;

    protected $fillable = [
        'lang_code',
        'dacars_car_categories_id',
        'name',
        'description',
        'content',
    ];

    protected $casts = [
        'dacars_car_categories_id' => 'integer',
    ];

    public function category()
    {
        return $this->belongsTo(CarCategory::class, 'dacars_car_categories_id');
    }

    public function scopeLang($q, string $code)
    {
        return $q->where('lang_code', $code);
    }
}
