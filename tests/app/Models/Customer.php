<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;

class Customer extends Authenticatable
{
    use HasApiTokens, Notifiable;

    protected $table = 'dacars_customers';

    protected $fillable = [
        'name','email','password','avatar','phone','dob','status',
        'remember_token','confirmed_at','email_verify_token',
    ];

    protected $hidden = ['password', 'remember_token', 'email_verify_token'];

    protected $casts = [
        'dob'          => 'date',
        'confirmed_at' => 'datetime',
    ];
}
