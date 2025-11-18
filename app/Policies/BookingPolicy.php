<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Booking;

class BookingPolicy
{
    public function viewAny(?User $user = null): bool { return true; }
    public function view(?User $user = null): bool { return true; }

    public function create(?User $user = null): bool
    {
        return $user && method_exists($user, 'hasRole')
            ? ($user->hasRole('admin') || $user->hasRole('moderator'))
            : true; // permite publicului să creeze rezervări (front)
    }

    public function update(User $user, Booking $b): bool
    {
        return $user->hasRole('admin') || $user->hasRole('moderator');
    }

    public function delete(User $user, Booking $b): bool
    {
        return $user->hasRole('admin');
    }
}
