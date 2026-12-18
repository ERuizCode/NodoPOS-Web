<?php

use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\CustomerController;
use App\Http\Controllers\Admin\DeviceController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\RegisterController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\StoreController;
use App\Http\Controllers\Admin\SupplierController;
use App\Http\Controllers\Admin\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->prefix('admin')->name('admin.')->group(function () {
    Route::resource('categories', CategoryController::class)->except('show');
    Route::get('products/export', [ProductController::class, 'export'])->name('products.export');
    Route::post('products/import', [ProductController::class, 'import'])->name('products.import');
    Route::resource('products', ProductController::class)->except('show');
    Route::resource('customers', CustomerController::class)->except('show');
    Route::post('customers/{customer}/payments', [CustomerController::class, 'collectPayment'])->name('customers.payments.store');
    Route::resource('suppliers', SupplierController::class)->except('show');
    Route::resource('stores', StoreController::class)->except('show');
    Route::resource('registers', RegisterController::class)->except('show');
    Route::get('devices', [DeviceController::class, 'index'])->name('devices.index');
    Route::post('devices/codes', [DeviceController::class, 'storeCode'])->name('devices.codes.store');
    Route::post('devices/{device}/revoke', [DeviceController::class, 'revoke'])->name('devices.revoke');
    Route::resource('users', UserController::class)->except('show');
    Route::resource('roles', RoleController::class)->except('show');
    Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
});
