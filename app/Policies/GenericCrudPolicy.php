<?php

namespace App\Policies;

use App\Models\User;

class GenericCrudPolicy
{
    public function viewAny(?User $user = null): bool { return true; }
    public function view(?User $user = null): bool { return true; }

    public function create(User $user): bool { return $this->isStaff($user); }
    public function update(User $user): bool { return $this->isStaff($user); }
    public function delete(User $user): bool { return $this->isStaff($user); }

    protected function isStaff(User $u): bool
    {
        return method_exists($u, 'hasRole') && ($u->hasRole('admin') || $u->hasRole('moderator'));
    }
}
