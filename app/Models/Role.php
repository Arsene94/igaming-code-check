<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Role extends Model
{
    protected $fillable = ['slug', 'name', 'description', 'is_default', 'created_by', 'updated_by'];

    protected $casts = ['is_default' => 'integer'];

    public function users()
    {
        // pivot este role_users (plural), nu role_user
        return $this->belongsToMany(User::class, 'role_users')->withTimestamps();
    }

    public function permissions()
    {
        return $this->belongsToMany(Permission::class, 'role_permissions')->withTimestamps();
    }
}
