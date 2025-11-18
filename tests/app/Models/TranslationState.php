<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TranslationState extends Model
{
    use HasFactory;

    protected $fillable = [
        'translatable_type',
        'translatable_id',
        'language',
        'fields',
        'is_manual',
        'last_error',
        'translated_at',
    ];

    protected $casts = [
        'translatable_id' => 'int',
        'is_manual' => 'bool',
        'fields' => 'array',
        'translated_at' => 'datetime',
    ];
}
