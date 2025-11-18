<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailTemplateTranslation extends Model
{
    protected $fillable = [
        'template',
        'lang_code',
        'contents',
    ];
}
