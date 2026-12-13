<?php

use App\Http\Controllers\Suppliers\PayableController;
use App\Http\Controllers\Suppliers\PayablePaymentController;
use App\Http\Controllers\Suppliers\PriceComparisonController;
use App\Http\Controllers\Suppliers\SupplierController;
use App\Http\Controllers\Suppliers\SupplierProductController;
use Illuminate\Support\Facades\Route;

// 04 / Supplier Management: suppliers, their prices and payments (purchasing_manage).
// Frontend-first: screens use sample data from App\Services\Suppliers\SupplierService;
// write actions validate, then answer with pending() (nothing is saved yet).
Route::prefix('suppliers')->name('suppliers.')->middleware('can:purchasing_manage')->group(function () {
    // Fixed paths first, before the {supplier} wildcard.
    Route::get('/price-comparison', PriceComparisonController::class)->name('comparison.index');

    Route::get('/payables', [PayableController::class, 'index'])->name('payables.index');
    Route::get('/payables/{payable}', [PayableController::class, 'show'])->name('payables.show');
    Route::post('/payables/{payable}/payments', [PayablePaymentController::class, 'store'])->name('payables.payments.store');
    Route::post('/payables/{payable}/payments/{number}/void', [PayablePaymentController::class, 'void'])->name('payables.payments.void');

    Route::resource('/', SupplierController::class)
        ->parameters(['' => 'supplier'])
        ->only(['index', 'create', 'store', 'show', 'edit', 'update']);
    Route::patch('/{supplier}/status', [SupplierController::class, 'updateStatus'])->name('status');

    Route::post('/{supplier}/products', [SupplierProductController::class, 'store'])->name('products.store');
    Route::put('/{supplier}/products/{product}', [SupplierProductController::class, 'update'])->name('products.update');
    Route::delete('/{supplier}/products/{product}', [SupplierProductController::class, 'destroy'])->name('products.destroy');
});
