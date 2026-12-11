<?php

use App\Http\Controllers\Purchasing\DeliveryController;
use App\Http\Controllers\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Purchasing\SupplierReturnController;
use Illuminate\Support\Facades\Route;

// 03 / Purchasing Management
Route::prefix('purchasing')->name('purchasing.')->group(function () {
    Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('orders.index');
    Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('orders.create');
    Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('orders.store');
    Route::get('/purchase-orders/{order}', [PurchaseOrderController::class, 'show'])->name('orders.show');
    Route::post('/purchase-orders/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('orders.cancel');

    Route::get('/deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
    Route::get('/deliveries/create', [DeliveryController::class, 'create'])->name('deliveries.create');
    Route::post('/deliveries', [DeliveryController::class, 'store'])->name('deliveries.store');
    Route::get('/deliveries/{delivery}', [DeliveryController::class, 'show'])->name('deliveries.show');

    Route::get('/supplier-returns', [SupplierReturnController::class, 'index'])->name('returns.index');
    Route::get('/supplier-returns/create', [SupplierReturnController::class, 'create'])->name('returns.create');
    Route::post('/supplier-returns', [SupplierReturnController::class, 'store'])->name('returns.store');
    Route::get('/supplier-returns/{return}', [SupplierReturnController::class, 'show'])->name('returns.show');
    Route::post('/supplier-returns/{return}/replaced', [SupplierReturnController::class, 'replaced'])->name('returns.replaced');
});
