<?php

namespace App\Policies;

use App\Models\User;

class StorePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage stores');
    }

    public function create(User $user): bool
    {
        return $user->can('manage stores');
    }

    public function update(User $user): bool
    {
        return $user->can('manage stores');
    }

    public function delete(User $user): bool
    {
        return $user->can('manage stores');
    }
}
