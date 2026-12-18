<?php

use App\Http\Controllers\InventoryController;
use App\Http\Controllers\InventoryCountController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\RegisterSessionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SaleController;
use App\Http\Controllers\StockTransferController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('register', [RegisterSessionController::class, 'show'])->name('register.show');
    Route::post('register/open', [RegisterSessionController::class, 'open'])->name('register.open');
    Route::get('register/{opening}/close', [RegisterSessionController::class, 'closeView'])->name('register.close.form');
    Route::post('register/{opening}/close', [RegisterSessionController::class, 'close'])->name('register.close');
    Route::post('register/{opening}/cash-movements', [RegisterSessionController::class, 'cashMovement'])->name('register.cash-movements.store');

    Route::get('pos', [PosController::class, 'index'])->name('pos.index');
    Route::post('pos/sales', [PosController::class, 'store'])->name('pos.sales.store');
    Route::post('pos/discount-authorization', [PosController::class, 'authorizeDiscount'])->name('pos.discount-authorization.store');

    Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
    Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    Route::get('sales/{sale}/receipt', [SaleController::class, 'receipt'])->name('sales.receipt');
    Route::post('sales/{sale}/cancel', [SaleController::class, 'cancel'])->name('sales.cancel');
    Route::post('sales/{sale}/returns', [SaleController::class, 'storeReturn'])->name('sales.returns.store');
    Route::get('sales/{sale}/returns/{saleReturn}/receipt', [SaleController::class, 'returnReceipt'])
        ->scopeBindings()
        ->name('sales.returns.receipt');

    Route::get('inventory', [InventoryController::class, 'index'])->name('inventory.index');
    Route::post('inventory/adjustments', [InventoryController::class, 'adjust'])->name('inventory.adjustments.store');
    Route::get('inventory/{product}/movements', [InventoryController::class, 'movements'])->name('inventory.movements');
    Route::get('inventory-counts', [InventoryCountController::class, 'index'])->name('inventory.counts.index');
    Route::post('inventory-counts', [InventoryCountController::class, 'store'])->name('inventory.counts.store');
    Route::get('inventory-counts/{count}', [InventoryCountController::class, 'show'])->name('inventory.counts.show');
    Route::put('inventory-counts/{count}', [InventoryCountController::class, 'update'])->name('inventory.counts.update');
    Route::post('inventory-counts/{count}/apply', [InventoryCountController::class, 'apply'])->name('inventory.counts.apply');
    Route::post('inventory-counts/{count}/cancel', [InventoryCountController::class, 'cancel'])->name('inventory.counts.cancel');

    Route::get('transfers', [StockTransferController::class, 'index'])->name('transfers.index');
    Route::get('transfers/create', [StockTransferController::class, 'create'])->name('transfers.create');
    Route::post('transfers', [StockTransferController::class, 'store'])->name('transfers.store');
    Route::get('transfers/{transfer}', [StockTransferController::class, 'show'])->name('transfers.show');
    Route::post('transfers/{transfer}/receive', [StockTransferController::class, 'receive'])->name('transfers.receive');
    Route::post('transfers/{transfer}/cancel', [StockTransferController::class, 'cancel'])->name('transfers.cancel');

    Route::get('purchases', [PurchaseController::class, 'index'])->name('purchases.index');
    Route::get('purchases/create', [PurchaseController::class, 'create'])->name('purchases.create');
    Route::post('purchases', [PurchaseController::class, 'store'])->name('purchases.store');
    Route::post('purchases/products', [PurchaseController::class, 'storeProduct'])->name('purchases.products.store');
    Route::get('purchases/{purchase}', [PurchaseController::class, 'show'])->name('purchases.show');
    Route::post('purchases/{purchase}/cancel', [PurchaseController::class, 'cancel'])->name('purchases.cancel');

    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/{report}/export', [ReportController::class, 'export'])
        ->whereIn('report', ['sales_by_day', 'by_store_cashier', 'by_product', 'closings'])
        ->name('reports.export');
});
