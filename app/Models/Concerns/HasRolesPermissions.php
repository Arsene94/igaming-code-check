<?php

namespace App\Models\Concerns;

use App\Models\Role;
use App\Models\Permission;

trait HasRolesPermissions
{
    public function roles()
    {
        return $this->belongsToMany(Role::class, 'role_users')->withTimestamps();
    }

    public function permissions()
    {
        // permisiuni agregate via roluri (fără tabel user_permissions)
        return Permission::query()
            ->select('permissions.*')
            ->join('role_permissions', 'role_permissions.permission_id', '=', 'permissions.id')
            ->join('role_users', 'role_users.role_id', '=', 'role_permissions.role_id')
            ->where('role_users.user_id', $this->getKey())
            ->distinct();
    }

    public function permissionNames(): array
    {
        if (!$this->getKey()) {
            return [];
        }

        if ($this->super_user) {
            return Permission::query()
                ->pluck('name')
                ->unique()
                ->values()
                ->all();
        }

        if (method_exists($this, 'relationLoaded') && $this->relationLoaded('roles')) {
            $roles = $this->roles;

            if (method_exists($roles, 'loadMissing')) {
                $roles->loadMissing('permissions');
            }

            return $roles
                ->flatMap(static fn ($role) => $role->permissions->pluck('name'))
                ->unique()
                ->values()
                ->all();
        }

        return $this->permissions()
            ->pluck('name')
            ->unique()
            ->values()
            ->all();
    }

    public function hasRole(string|array $slugs): bool
    {
        $slugs = (array) $slugs;
        return $this->roles()->whereIn('slug', $slugs)->exists();
    }

    public function hasPermission(string $permissionName): bool
    {
        // super_user are tot
        if ($this->super_user) {
            return true;
        }

        return $this->permissions()
            ->where('permissions.name', $permissionName)
            ->exists();
    }

    public function assignRole(Role|string $role): void
    {
        $roleModel = $role instanceof Role ? $role : Role::where('slug', $role)->firstOrFail();
        $this->roles()->syncWithoutDetaching([$roleModel->id]);
    }

    public function removeRole(Role|string $role): void
    {
        $roleModel = $role instanceof Role ? $role : Role::where('slug', $role)->firstOrFail();
        $this->roles()->detach($roleModel->id);
    }
}
