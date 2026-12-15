<?php

use App\Http\Controllers\Sales\ReturnController;
use App\Http\Controllers\Sales\SaleCancellationController;
use App\Http\Controllers\Sales\SaleController;
use App\Http\Middleware\EnsureStoreOpen;
use Illuminate\Support\Facades\Route;

// 05 / Sales Management
// On the database (phase 3): SaleService and ReturnService save, move stock
// through StockLedger and write the audit trail.
// Sales are never deleted: cancellations are requested (sales_void) and the
// owner approves or rejects them (approve).
// New sales and returns only while the shop is open (EnsureStoreOpen).
Route::prefix('sales')->name('sales.')->group(function () {
    // Fixed paths first, before the {sale} wildcard.
    Route::middleware('can:sales_returns')->group(function () {
        Route::get('/returns', [ReturnController::class, 'index'])->name('returns.index');
        Route::get('/returns/create', [ReturnController::class, 'create'])->name('returns.create');
        Route::post('/returns', [ReturnController::class, 'store'])->middleware(EnsureStoreOpen::class)->name('returns.store');
        Route::get('/returns/{return}', [ReturnController::class, 'show'])->name('returns.show');
    });

    Route::middleware('can:sales_record')->group(function () {
        Route::get('/', [SaleController::class, 'index'])->name('index');
        Route::get('/create', [SaleController::class, 'create'])->name('create');
        Route::post('/', [SaleController::class, 'store'])->middleware(EnsureStoreOpen::class)->name('store');
        Route::get('/{sale}', [SaleController::class, 'show'])->name('show');
        Route::post('/{sale}/release', [SaleController::class, 'release'])->name('release');
    });

    Route::post('/{sale}/cancellation', [SaleCancellationController::class, 'store'])->middleware('can:sales_void')->name('cancellation.store');
    Route::middleware('can:approve')->group(function () {
        Route::post('/{sale}/cancellation/approve', [SaleCancellationController::class, 'approve'])->name('cancellation.approve');
        Route::post('/{sale}/cancellation/reject', [SaleCancellationController::class, 'reject'])->name('cancellation.reject');
    });
});
