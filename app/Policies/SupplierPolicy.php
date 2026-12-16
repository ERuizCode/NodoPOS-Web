<?php

namespace App\Policies;

use App\Models\User;

class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage suppliers');
    }

    public function create(User $user): bool
    {
        return $user->can('manage suppliers');
    }

    public function update(User $user): bool
    {
        return $user->can('manage suppliers');
    }

    public function delete(User $user): bool
    {
        return $user->can('manage suppliers');
    }
}
