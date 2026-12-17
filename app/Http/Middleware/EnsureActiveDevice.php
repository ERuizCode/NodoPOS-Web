<?php

namespace App\Http\Middleware;

use App\Exceptions\SyncException;
use App\Models\Device;
use App\Models\Register;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Only a non-revoked Device with the "sync" ability, on an active register and store, gets through. */
class EnsureActiveDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var mixed $device Sanctum may resolve any tokenable. */
        $device = $request->user();

        if (! $device instanceof Device) {
            throw new SyncException('sync.unauthenticated', 401);
        }
        if ($device->revoked_at !== null) {
            throw new SyncException('sync.device_revoked', 401);
        }
        if (! $device->tokenCan('sync')) {
            throw new SyncException('sync.forbidden', 403);
        }

        $register = Register::withTrashed()->with(['store' => fn ($query) => $query->withTrashed()])->find($device->register_id);
        if ($register === null || $register->trashed() || ! $register->active || $register->store->trashed() || ! $register->store->active) {
            throw new SyncException('sync.register_unavailable', 403);
        }

        // At most one write per minute.
        if ($device->last_synced_at === null || $device->last_synced_at->lt(now()->subMinute())) {
            $device->forceFill(['last_synced_at' => now()])->saveQuietly();
        }

        return $next($request);
    }
}
