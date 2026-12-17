<?php

namespace App\Policies;

use App\Models\RegisterOpening;
use App\Models\User;

class RegisterOpeningPolicy
{
    public function open(User $user): bool
    {
        return $user->can('open register');
    }

    // Admin bypasses this through Gate::before, so the "still open" check lives in the service too.
    public function close(User $user, RegisterOpening $opening): bool
    {
        return $user->can('close register')
            && $opening->user_id === $user->id
            && $user->canAccessStore($opening->store_id);
    }
}
