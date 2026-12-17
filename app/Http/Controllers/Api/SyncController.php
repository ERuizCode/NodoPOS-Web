<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ChangeCounter;
use App\Models\Device;
use App\Services\Sync\PairingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SyncController extends Controller
{
    public function status(Request $request): JsonResponse
    {
        /** @var Device $device Guaranteed by the "device" middleware. */
        $device = $request->user();
        $device->load(['register' => fn ($query) => $query->with('store')]);

        return response()->json(
            PairingService::context($device, $device->register) + ['change_number' => ChangeCounter::current()],
        );
    }
}
