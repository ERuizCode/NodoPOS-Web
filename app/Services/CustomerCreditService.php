<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\CustomerCreditEntry;
use App\Models\RegisterOpening;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerCreditService
{
    /**
     * Locks the customer and checks that charging this amount keeps the balance within its limit.
     * Call inside the caller's transaction, before booking the charge.
     */
    public function assertAvailable(string $customerId, int $amount, string $errorKey): Customer
    {
        $customer = Customer::query()->whereKey($customerId)->lockForUpdate()->first();

        if ($customer === null || $customer->credit_limit_cents <= 0) {
            throw ValidationException::withMessages([$errorKey => __('credit.not_enabled')]);
        }

        if ($customer->creditBalance() + $amount > $customer->credit_limit_cents) {
            throw ValidationException::withMessages([$errorKey => __('credit.limit_exceeded')]);
        }

        return $customer;
    }

    /** Books a signed change to the customer's balance (positive: the customer owes more). */
    public function book(string $customerId, string $type, int $amount, User $user, string $storeId, ?Model $source, ?string $openingId = null): CustomerCreditEntry
    {
        $entry = new CustomerCreditEntry([
            'customer_id' => $customerId,
            'store_id' => $storeId,
            'user_id' => $user->id,
            'register_opening_id' => $openingId,
            'type' => $type,
            'amount_cents' => $amount,
            'occurred_at' => now(),
        ]);
        $entry->source()->associate($source);
        $entry->save();

        return $entry;
    }

    /** A customer pays part of its balance in cash at the user's open register session. */
    public function collect(User $user, Customer $customer, int $amount): CustomerCreditEntry
    {
        return DB::transaction(function () use ($user, $customer, $amount) {
            $opening = RegisterOpening::query()->where('user_id', $user->id)->where('status', 'open')->lockForUpdate()->first();

            if ($opening === null || ! $user->canAccessStore($opening->store_id)) {
                throw ValidationException::withMessages(['amount' => __('credit.no_open_session')]);
            }

            $customer = Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail();

            if ($amount > $customer->creditBalance()) {
                throw ValidationException::withMessages(['amount' => __('credit.payment_too_large')]);
            }

            return $this->book($customer->id, 'payment', -$amount, $user, $opening->store_id, null, $opening->id);
        });
    }
}
