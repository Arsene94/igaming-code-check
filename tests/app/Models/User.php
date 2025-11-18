<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use App\Models\Concerns\HasRolesPermissions;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class User extends Authenticatable
{
    use HasApiTokens, Notifiable, HasRolesPermissions;

    protected $fillable = [
        'first_name', 'last_name', 'email', 'username', 'password',
        'avatar', 'super_user', 'manage_supers', 'last_login', 'email_verified_at',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'super_user' => 'bool',
        'manage_supers' => 'bool',
        'last_login' => 'datetime',
        'email_verified_at' => 'datetime',
    ];

    public function avatarMedia(): BelongsTo
    {
        // dacă ai o tabelă media (ex: files), pune modelul corect + FK
        return $this->belongsTo(File::class, 'avatar');
    }

    public function getNameAttribute(): ?string
    {
        $firstName = isset($this->attributes['first_name']) ? trim((string) $this->attributes['first_name']) : '';
        $lastName = isset($this->attributes['last_name']) ? trim((string) $this->attributes['last_name']) : '';

        $fullName = trim($firstName . ' ' . $lastName);

        if ($fullName !== '') {
            return $fullName;
        }

        if (! empty($this->attributes['username'])) {
            return (string) $this->attributes['username'];
        }

        if (! empty($this->attributes['email'])) {
            return (string) $this->attributes['email'];
        }

        return null;
    }
}
