<?php

use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Settings\AppearanceController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('settings/appearance', [AppearanceController::class, 'edit'])->name('appearance.edit');
    Route::patch('settings/appearance', [AppearanceController::class, 'update'])->name('appearance.update');
    Route::delete('settings/appearance', [AppearanceController::class, 'destroy'])->name('appearance.destroy');
    Route::put('settings/appearance/default', [AppearanceController::class, 'storeDefault'])->name('appearance.default');
    Route::get('settings/accessibility', [AppearanceController::class, 'editAccessibility'])->name('accessibility.edit');
    Route::delete('settings/accessibility', [AppearanceController::class, 'destroyAccessibility'])->name('accessibility.destroy');
    Route::inertia('settings/language', 'settings/Language')->name('language.edit');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('settings/security', [SecurityController::class, 'edit'])
        ->middleware(RequirePassword::class)
        ->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::put('settings/pin', [SecurityController::class, 'updatePin'])
        ->middleware('throttle:6,1')
        ->name('pin.update');

    Route::get('settings/business', [SettingsController::class, 'edit'])->name('business.edit');
    Route::put('settings/business', [SettingsController::class, 'update'])->name('business.update');
});
