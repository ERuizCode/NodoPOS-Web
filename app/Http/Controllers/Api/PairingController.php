<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PairDeviceRequest;
use App\Services\Sync\PairingService;
use Illuminate\Http\JsonResponse;

class PairingController extends Controller
{
    public function store(PairDeviceRequest $request, PairingService $service): JsonResponse
    {
        return response()->json($service->pair($request->string('code')->toString(), $request->string('device_name')->toString()));
    }
}
