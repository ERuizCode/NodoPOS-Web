<?php

namespace App\Policies;

use App\Models\Purchase;
use App\Models\User;

class PurchasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('record stock entries');
    }

    public function create(User $user): bool
    {
        return $user->can('record stock entries');
    }

    public function view(User $user, Purchase $purchase): bool
    {
        return $this->viewAny($user) && $user->canAccessStore($purchase->store_id);
    }

    public function cancel(User $user, Purchase $purchase): bool
    {
        return $user->can('record stock entries') && $user->canAccessStore($purchase->store_id);
    }
}
