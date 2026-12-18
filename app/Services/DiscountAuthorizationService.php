<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * A supervisor's PIN lets a cashier without "apply discounts" give one discounted sale.
 * The authorization lives in the cashier's session, tied to the cashier and the store, for the next sale only.
 */
class DiscountAuthorizationService
{
    public const SESSION_KEY = 'pos.discount_authorization';

    public const MINUTES = 10;

    /** Wrong PINs allowed per cashier each minute, so a PIN cannot be guessed. */
    public const MAX_ATTEMPTS = 5;

    /**
     * Active users with a PIN who may give discounts at the store, other than the cashier.
     *
     * @return Collection<int, User>
     */
    public function supervisors(User $cashier, string $storeId): Collection
    {
        // shortcut: checks permissions per user in PHP, fine for the few users of a business; move to a query if there are hundreds.
        return User::query()
            ->where('active', true)
            ->whereNotNull('pin_hash')
            ->whereKeyNot($cashier->id)
            ->orderBy('name')
            ->get()
            ->filter(fn (User $user) => $user->can('apply discounts') && $user->canAccessStore($storeId))
            ->values();
    }

    public function authorize(Session $session, User $cashier, string $storeId, string $supervisorId, string $pin): User
    {
        $key = 'pos-pin:'.$cashier->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['pin' => __('pos.pin_throttled', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        $supervisor = $this->supervisors($cashier, $storeId)->firstWhere('id', $supervisorId);

        // One message for an unknown supervisor and a wrong PIN, so it tells nothing about which failed.
        if ($supervisor === null || ! Hash::check($pin, (string) $supervisor->pin_hash)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages(['pin' => __('pos.pin_invalid')]);
        }

        RateLimiter::clear($key);

        $session->put(self::SESSION_KEY, [
            'supervisor_id' => $supervisor->id,
            'cashier_id' => $cashier->id,
            'store_id' => $storeId,
            'expires_at' => now()->addMinutes(self::MINUTES)->getTimestamp(),
        ]);

        return $supervisor;
    }

    /** The supervisor whose authorization still holds for this cashier at this store, or null. */
    public function current(Session $session, User $cashier, string $storeId): ?User
    {
        $data = $session->get(self::SESSION_KEY);

        if (! is_array($data)
            || ($data['cashier_id'] ?? null) !== $cashier->id
            || ($data['store_id'] ?? null) !== $storeId
            || (int) ($data['expires_at'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        // The supervisor may have lost the permission, the store or the PIN since.
        return $this->supervisors($cashier, $storeId)->firstWhere('id', $data['supervisor_id'] ?? null);
    }

    public function forget(Session $session): void
    {
        $session->forget(self::SESSION_KEY);
    }
}
