<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PullRequest;
use App\Http\Requests\Api\PushRequest;
use App\Models\ChangeCounter;
use App\Models\Device;
use App\Services\Sync\PairingService;
use App\Services\Sync\SyncPullService;
use App\Services\Sync\SyncPushService;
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

    public function pull(PullRequest $request, SyncPullService $service): JsonResponse
    {
        /** @var Device $device Guaranteed by the "device" middleware. */
        $device = $request->user();

        return response()->json($service->pull($device, $request->since(), $request->limit()));
    }

    public function push(PushRequest $request, SyncPushService $service): JsonResponse
    {
        /** @var Device $device Guaranteed by the "device" middleware. */
        $device = $request->user();

        return response()->json($service->push($device, $request->validated()));
    }
}
