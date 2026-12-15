<?php

use App\Http\Controllers\Suppliers\PayableController;
use App\Http\Controllers\Suppliers\PayablePaymentController;
use App\Http\Controllers\Suppliers\SupplierController;
use App\Http\Controllers\Suppliers\SupplierProductController;
use Illuminate\Support\Facades\Route;

// 04 / Supplier Management: suppliers, what they sell and their payments.
// Viewing suppliers and paying their invoices needs purchasing_manage; adding
// or editing a supplier and the products it sells is the owner's
// (suppliers_manage, client decision Dec 2026).
Route::prefix('suppliers')->name('suppliers.')->middleware('can:purchasing_manage')->group(function () {
    // Fixed paths first, before the {supplier} wildcard.
    Route::get('/payables', [PayableController::class, 'index'])->name('payables.index');
    Route::get('/payables/{payable}', [PayableController::class, 'show'])->name('payables.show');
    Route::post('/payables/{payable}/payments', [PayablePaymentController::class, 'store'])->name('payables.payments.store');
    Route::post('/payables/{payable}/payments/{number}/void', [PayablePaymentController::class, 'void'])->name('payables.payments.void');

    Route::middleware('can:suppliers_manage')->group(function () {
        Route::get('/create', [SupplierController::class, 'create'])->name('create');
        Route::post('/', [SupplierController::class, 'store'])->name('store');
        Route::get('/{supplier}/edit', [SupplierController::class, 'edit'])->name('edit');
        Route::match(['put', 'patch'], '/{supplier}', [SupplierController::class, 'update'])->name('update');
        Route::patch('/{supplier}/status', [SupplierController::class, 'updateStatus'])->name('status');
        Route::post('/{supplier}/products', [SupplierProductController::class, 'store'])->name('products.store');
        Route::delete('/{supplier}/products/{product}', [SupplierProductController::class, 'destroy'])->name('products.destroy');
    });

    Route::get('/', [SupplierController::class, 'index'])->name('index');
    Route::get('/{supplier}', [SupplierController::class, 'show'])->name('show');
});
