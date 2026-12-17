<?php

namespace App\Services;

use App\Models\CashMovement;
use App\Models\RegisterOpening;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CashMovementService
{
    /** Records cash added to or taken out of an open register session. */
    public function record(User $user, RegisterOpening $opening, string $type, int $amountCents, string $reason): CashMovement
    {
        return DB::transaction(function () use ($user, $opening, $type, $amountCents, $reason) {
            $opening = RegisterOpening::query()->whereKey($opening->id)->lockForUpdate()->firstOrFail();

            if ($opening->status !== 'open') {
                throw ValidationException::withMessages(['amount' => __('cash_movements.not_open')]);
            }

            return CashMovement::create([
                'store_id' => $opening->store_id,
                'register_id' => $opening->register_id,
                'register_opening_id' => $opening->id,
                'user_id' => $user->id,
                'type' => $type,
                'amount_cents' => $amountCents,
                'reason' => $reason,
                'occurred_at' => now(),
            ]);
        });
    }
}
