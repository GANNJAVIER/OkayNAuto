<?php

use App\Http\Controllers\Sales\ReturnController;
use App\Http\Controllers\Sales\SaleCancellationController;
use App\Http\Controllers\Sales\SaleController;
use Illuminate\Support\Facades\Route;

// 05 / Sales Management
// Frontend-first: screens use sample data from App\Services\Sales; write
// actions validate, then answer with pending() (nothing is saved yet).
// Sales are never deleted: cancellations are requested and approved instead.
Route::prefix('sales')->name('sales.')->group(function () {
    // Fixed paths first, before the {sale} wildcard.
    Route::get('/returns', [ReturnController::class, 'index'])->name('returns.index');
    Route::get('/returns/create', [ReturnController::class, 'create'])->name('returns.create');
    Route::post('/returns', [ReturnController::class, 'store'])->name('returns.store');
    Route::get('/returns/{return}', [ReturnController::class, 'show'])->name('returns.show');

    Route::get('/', [SaleController::class, 'index'])->name('index');
    Route::get('/create', [SaleController::class, 'create'])->name('create');
    Route::post('/', [SaleController::class, 'store'])->name('store');
    Route::get('/{sale}', [SaleController::class, 'show'])->name('show');
    Route::post('/{sale}/release', [SaleController::class, 'release'])->name('release');

    Route::post('/{sale}/cancellation', [SaleCancellationController::class, 'store'])->name('cancellation.store');
    Route::post('/{sale}/cancellation/approve', [SaleCancellationController::class, 'approve'])->name('cancellation.approve');
    Route::post('/{sale}/cancellation/reject', [SaleCancellationController::class, 'reject'])->name('cancellation.reject');
});
