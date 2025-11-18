<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FaqTranslation extends Model
{
    protected $table = 'dacars_faqs_translations';

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = null;

    protected $fillable = ['lang_code', 'dacars_faqs_id', 'question', 'answer'];

    public function faq()
    {
        return $this->belongsTo(Faq::class, 'dacars_faqs_id');
    }
}
