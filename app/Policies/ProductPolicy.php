<?php

namespace App\Policies;

use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('manage products');
    }

    public function create(User $user): bool
    {
        return $user->can('manage products');
    }

    public function update(User $user): bool
    {
        return $user->can('manage products');
    }

    public function delete(User $user): bool
    {
        return $user->can('manage products');
    }

    public function editStorePrices(User $user): bool
    {
        return $user->can('edit prices');
    }
}
