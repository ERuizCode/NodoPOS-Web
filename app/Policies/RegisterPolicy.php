<?php

namespace App\Policies;

use App\Models\User;

class RegisterPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage registers');
    }

    public function create(User $user): bool
    {
        return $user->can('manage registers');
    }

    public function update(User $user): bool
    {
        return $user->can('manage registers');
    }

    public function delete(User $user): bool
    {
        return $user->can('manage registers');
    }
}
