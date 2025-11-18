<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FaqCategoryTranslation extends Model
{
    protected $table = 'dacars_faq_categories_translations';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['lang_code', 'dacars_faq_categories_id', 'name'];

    public function category()
    {
        return $this->belongsTo(FaqCategory::class, 'dacars_faq_categories_id');
    }
}
