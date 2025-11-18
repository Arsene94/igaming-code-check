<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailTemplateSettingTranslation extends Model
{
    protected $table = 'mail_template_settings_translations';

    public $timestamps = false;

    protected $fillable = [
        'lang_code',
        'mail_template_setting_id',
        'title',
        'subject',
    ];
}
