<?php

use App\Http\Controllers\PosController;
use App\Http\Controllers\RegisterSessionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('register', [RegisterSessionController::class, 'show'])->name('register.show');
    Route::post('register/open', [RegisterSessionController::class, 'open'])->name('register.open');
    Route::get('register/{opening}/close', [RegisterSessionController::class, 'closeView'])->name('register.close.form');
    Route::post('register/{opening}/close', [RegisterSessionController::class, 'close'])->name('register.close');

    Route::get('pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('pos/sales', [PosController::class, 'store'])->name('pos.sales.store');
});
