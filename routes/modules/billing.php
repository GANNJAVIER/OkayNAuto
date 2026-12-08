<?php

use App\Http\Controllers\Billing\CustomerController;
use App\Http\Controllers\Billing\PaymentController;
use App\Http\Controllers\Billing\StatementController;
use Illuminate\Support\Facades\Route;

// 06 / Customer and Billing Management
// The sidebar and dashboard link to these route names: keep them.
Route::prefix('billing')->name('billing.')->group(function () {
    Route::resource('customers', CustomerController::class)->except(['destroy']);
    Route::post('/customers/{customer}/credit-exception', [CustomerController::class, 'creditException'])->name('customers.credit-exception');

    Route::get('/statements', [StatementController::class, 'index'])->name('statements.index');
    Route::get('/statements/{customer}', [StatementController::class, 'show'])->name('statements.show');

    Route::resource('payments', PaymentController::class)->only(['index', 'create', 'store', 'show']);
});
