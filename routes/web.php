<?php

use App\Http\Controllers\BrandIconController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::get('brand-icon', BrandIconController::class)->name('brand-icon');
Route::post('locale', LocaleController::class)->name('locale.update');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::inertia('about', 'About', ['version' => config('app.version')])->name('about');
});

require __DIR__.'/settings.php';
require __DIR__.'/admin.php';
require __DIR__.'/pos.php';
