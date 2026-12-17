<?php

namespace App\Policies;

use App\Models\InventoryCount;
use App\Models\User;

class InventoryCountPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('view inventory');
    }

    public function view(User $user, InventoryCount $count): bool
    {
        return $user->can('view inventory') && $user->canAccessStore($count->store_id);
    }

    public function create(User $user): bool
    {
        return $user->can('adjust inventory');
    }

    /** Saving lines, applying and cancelling. */
    public function update(User $user, InventoryCount $count): bool
    {
        return $user->can('adjust inventory') && $user->canAccessStore($count->store_id);
    }
}
