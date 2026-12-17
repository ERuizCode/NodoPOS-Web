<?php

namespace App\Services;

use App\Models\Device;
use App\Models\PairingCode;
use App\Models\Register;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pairing codes and revocation of desktop devices.
 *
 * Pairing itself (creating the Device from a code) lives in the API: pairing a register that
 * already has an active device revokes the old one.
 */
class DeviceService
{
    public const CODE_ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public const CODE_LENGTH = 8;

    public const CODE_TTL_MINUTES = 15;

    public static function hashCode(string $code): string
    {
        return hash('sha256', strtoupper(trim($code)));
    }

    /**
     * Returns the plain code; only its hash is stored, so it can be shown just once.
     */
    public function generateCode(User $user, Register $register): string
    {
        $register->load(['store' => fn ($query) => $query->withTrashed()]);
        $store = $register->store;

        if ($register->trashed() || ! $register->active || $store->trashed() || ! $store->active || ! $user->canAccessStore($store)) {
            throw ValidationException::withMessages(['register_id' => __('register_sessions.store_not_allowed')]);
        }

        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        DB::transaction(function () use ($user, $register, $code) {
            PairingCode::query()->where('register_id', $register->id)->whereNull('used_at')->delete();

            PairingCode::create([
                'register_id' => $register->id,
                'code_hash' => self::hashCode($code),
                'expires_at' => now()->addMinutes(self::CODE_TTL_MINUTES),
                'user_id' => $user->id,
            ]);
        });

        return $code;
    }

    public function revoke(User $user, Device $device): void
    {
        $register = Register::withTrashed()->findOrFail($device->register_id);

        if (! $user->canAccessStore($register->store_id)) {
            throw ValidationException::withMessages(['device' => __('register_sessions.store_not_allowed')]);
        }

        DB::transaction(function () use ($device) {
            if ($device->revoked_at === null) {
                $device->update(['revoked_at' => now()]);
            }

            $device->tokens()->delete();
        });
    }
}
