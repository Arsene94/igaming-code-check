<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MailBrandingSetting extends Model
{
    protected $fillable = [
        'site',
        'colors',
    ];

    protected $casts = [
        'site' => 'array',
        'colors' => 'array',
    ];
}
