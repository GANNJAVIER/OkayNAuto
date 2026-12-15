<?php

use App\Http\Controllers\Purchasing\DeliveryController;
use App\Http\Controllers\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Purchasing\SupplierReturnController;
use App\Http\Middleware\EnsureStoreOpen;
use Illuminate\Support\Facades\Route;

// 03 / Purchasing Management
// Purchase orders: created and cancelled with purchasing_orders (owner-only until
// the client decides who may order); read by whoever orders or receives
// (purchasing_view). Deliveries and supplier returns move stock: inventory_stock.
// New orders, deliveries and supplier returns only while the shop is open (EnsureStoreOpen).
Route::prefix('purchasing')->name('purchasing.')->group(function () {
    Route::middleware('can:purchasing_view')->group(function () {
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('orders.index');
        Route::get('/purchase-orders/{order}', [PurchaseOrderController::class, 'show'])->name('orders.show');
    });

    Route::middleware('can:purchasing_orders')->group(function () {
        Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('orders.create');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->middleware(EnsureStoreOpen::class)->name('orders.store');
        Route::post('/purchase-orders/{order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('orders.cancel');
    });

    Route::middleware('can:inventory_stock')->group(function () {
        Route::get('/deliveries', [DeliveryController::class, 'index'])->name('deliveries.index');
        Route::get('/deliveries/create', [DeliveryController::class, 'create'])->name('deliveries.create');
        Route::post('/deliveries', [DeliveryController::class, 'store'])->middleware(EnsureStoreOpen::class)->name('deliveries.store');
        Route::get('/deliveries/{delivery}', [DeliveryController::class, 'show'])->name('deliveries.show');

        Route::get('/supplier-returns', [SupplierReturnController::class, 'index'])->name('returns.index');
        Route::get('/supplier-returns/create', [SupplierReturnController::class, 'create'])->name('returns.create');
        Route::post('/supplier-returns', [SupplierReturnController::class, 'store'])->middleware(EnsureStoreOpen::class)->name('returns.store');
        Route::get('/supplier-returns/{return}', [SupplierReturnController::class, 'show'])->name('returns.show');
        Route::post('/supplier-returns/{return}/replaced', [SupplierReturnController::class, 'replaced'])->name('returns.replaced');
    });
});
