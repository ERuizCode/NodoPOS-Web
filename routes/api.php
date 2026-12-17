<?php

use App\Http\Controllers\Api\PairingController;
use App\Http\Controllers\Api\SyncController;
use Illuminate\Support\Facades\Route;

Route::post('devices/pair', [PairingController::class, 'store'])->middleware('throttle:pairing')->name('api.devices.pair');

Route::middleware(['throttle:sync-ip', 'auth:sanctum', 'device', 'throttle:sync'])->group(function () {
    Route::get('sync/status', [SyncController::class, 'status'])->name('api.sync.status');
    Route::get('sync/pull', [SyncController::class, 'pull'])->name('api.sync.pull');
    Route::post('sync/push', [SyncController::class, 'push'])->name('api.sync.push');
});
