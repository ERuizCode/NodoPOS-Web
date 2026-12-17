<?php

namespace App\Services\Sync;

use App\Exceptions\SyncException;
use App\Models\Device;
use App\Models\PairingCode;
use App\Models\Register;
use App\Services\DeviceService;
use Illuminate\Support\Facades\DB;

class PairingService
{
    /**
     * Exchanges a pairing code for a device token. Pairing replaces the register's previous device.
     *
     * @return array<string, mixed>
     */
    public function pair(string $code, string $deviceName): array
    {
        return DB::transaction(function () use ($code, $deviceName) {
            $pairing = PairingCode::query()->where('code_hash', DeviceService::hashCode($code))->lockForUpdate()->first();

            if ($pairing === null) {
                throw new SyncException('sync.invalid_code');
            }
            if ($pairing->used_at !== null) {
                throw new SyncException('sync.code_used');
            }
            if ($pairing->expires_at->isPast()) {
                throw new SyncException('sync.code_expired');
            }

            $register = Register::withTrashed()->with(['store' => fn ($query) => $query->withTrashed()])->lockForUpdate()->find($pairing->register_id);
            if ($register === null || $register->trashed() || ! $register->active || $register->store->trashed() || ! $register->store->active) {
                throw new SyncException('sync.register_unavailable');
            }

            $device = Device::query()->where('register_id', $register->id)->lockForUpdate()->first() ?? new Device(['register_id' => $register->id]);
            if ($device->exists) {
                $device->tokens()->delete();
            }
            $device->fill(['name' => $deviceName, 'revoked_at' => null, 'last_synced_at' => null])->save();

            $pairing->update(['used_at' => now(), 'device_id' => $device->id]);
            PairingCode::query()->where('register_id', $register->id)->whereNull('used_at')->delete();

            return ['token' => $device->createToken('sync', ['sync'])->plainTextToken] + self::context($device, $register);
        });
    }

    /**
     * Device, store and register data shared by pairing and the status endpoint.
     *
     * @return array<string, mixed>
     */
    public static function context(Device $device, Register $register): array
    {
        $store = $register->store;

        return [
            'device' => ['id' => $device->id, 'name' => $device->name],
            'store' => [
                'id' => $store->id,
                'code' => $store->code,
                'name' => $store->name,
                'locale' => $store->locale,
                'address' => $store->address,
                'phone' => $store->phone,
                'tax_id' => $store->tax_id,
            ],
            'register' => ['id' => $register->id, 'code' => $register->code, 'name' => $register->name],
            'schema_version' => (int) DB::table('schema_versions')->max('version'),
            'server_time' => now()->toIso8601ZuluString(),
        ];
    }
}
