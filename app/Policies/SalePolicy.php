<?php

namespace App\Policies;

use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\User;

class SalePolicy
{
    public function create(User $user): bool
    {
        return $user->can('sell');
    }

    public function viewAny(User $user): bool
    {
        return $user->can('sell') || $user->can('cancel sales') || $user->can('reprint receipts') || $user->can('return sales');
    }

    public function view(User $user, Sale $sale): bool
    {
        return $this->viewAny($user)
            && $user->canAccessStore($sale->store_id)
            && ($sale->user_id === $user->id || $user->can('cancel sales') || $user->can('reprint receipts') || $user->can('return sales'));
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

    /** Whoever made the return may print it while their session is open; later prints need 'reprint receipts'. */
    public function printReturnReceipt(User $user, Sale $sale, SaleReturn $saleReturn): bool
    {
        return $user->canAccessStore($sale->store_id)
            && ($user->can('reprint receipts')
                || ($saleReturn->user_id === $user->id && $saleReturn->registerOpening()->where('status', 'open')->exists()));
    }

    public function return(User $user, Sale $sale): bool
    {
        return $user->can('return sales') && $user->canAccessStore($sale->store_id);
    }
}
