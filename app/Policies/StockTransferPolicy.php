<?php

namespace App\Policies;

use App\Models\StockTransfer;
use App\Models\User;

class StockTransferPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('transfer stock');
    }

    public function create(User $user): bool
    {
        return $user->can('transfer stock');
    }

    public function view(User $user, StockTransfer $transfer): bool
    {
        return $this->viewAny($user)
            && ($user->canAccessStore($transfer->from_store_id) || $user->canAccessStore($transfer->to_store_id));
    }

    /** Only the destination confirms what arrived. */
    public function receive(User $user, StockTransfer $transfer): bool
    {
        return $user->can('transfer stock') && $user->canAccessStore($transfer->to_store_id);
    }

    /** Only the origin takes back what it sent. */
    public function cancel(User $user, StockTransfer $transfer): bool
    {
        return $user->can('transfer stock') && $user->canAccessStore($transfer->from_store_id);
    }
}
