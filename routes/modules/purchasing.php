<?php

use App\Http\Controllers\Purchasing\DeliveryController;
use App\Http\Controllers\Purchasing\PurchaseOrderController;
use App\Http\Controllers\Purchasing\SupplierReturnController;
use Illuminate\Support\Facades\Route;

// 03 / Purchasing Management
Route::prefix('purchasing')->name('purchasing.')->group(function () {
    Route::resource('purchase-orders', PurchaseOrderController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->names('orders')
        ->parameters(['purchase-orders' => 'order']);
    Route::resource('deliveries', DeliveryController::class)->only(['index', 'create', 'store']);
    Route::resource('supplier-returns', SupplierReturnController::class)
        ->only(['index', 'store'])
        ->names('returns');
});
