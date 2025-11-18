<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MailTemplateSetting extends Model
{
    protected $fillable = [
        'template',
        'title',
        'subject',
        'attachments',
    ];

    protected $casts = [
        'attachments' => 'array',
    ];

    public function translations(): HasMany
    {
        return $this->hasMany(MailTemplateSettingTranslation::class);
    }

    public function translated(?string $lang = null): array
    {
        $lang = $lang ?: app()->getLocale();

        $translation = $this->relationLoaded('translations')
            ? $this->translations->firstWhere('lang_code', $lang)
            : $this->translations()->where('lang_code', $lang)->first();

        return [
            'title' => $translation->title ?? $this->title,
            'subject' => $translation->subject ?? $this->subject,
        ];
    }
}
