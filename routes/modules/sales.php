<?php

use App\Http\Controllers\Sales\SaleController;
use App\Http\Controllers\Sales\SalesReturnController;
use Illuminate\Support\Facades\Route;

// 05 / Sales Management
// Completed transactions are never deleted: they are cancelled or returned.
Route::get('/sales/returns', [SalesReturnController::class, 'index'])->name('sales.returns.index');
Route::post('/sales/returns', [SalesReturnController::class, 'store'])->name('sales.returns.store');

Route::resource('sales', SaleController::class)->only(['index', 'create', 'store', 'show']);
Route::post('/sales/{sale}/cancel', [SaleController::class, 'cancel'])->name('sales.cancel');
