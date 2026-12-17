<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\User;

class SalePolicy
{
    public function create(User $user): bool
    {
        return $user->can('sell');
    }

    public function viewAny(User $user): bool
    {
        return $user->can('sell') || $user->can('cancel sales') || $user->can('reprint receipts');
    }

    public function view(User $user, Sale $sale): bool
    {
        return $this->viewAny($user)
            && $user->canAccessStore($sale->store_id)
            && ($sale->user_id === $user->id || $user->can('cancel sales') || $user->can('reprint receipts'));
    }

    /** The seller may print their own sale while the session is open; later prints need 'reprint receipts'. */
    public function printReceipt(User $user, Sale $sale): bool
    {
        if (! $user->canAccessStore($sale->store_id)) {
            return false;
        }

        return $user->can('reprint receipts')
            || ($user->can('sell') && $sale->user_id === $user->id && $sale->registerOpening()->where('status', 'open')->exists());
    }

    public function cancel(User $user, Sale $sale): bool
    {
        return $user->can('cancel sales') && $user->canAccessStore($sale->store_id);
    }
}
