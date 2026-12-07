<?php

use App\Http\Controllers\Billing\CustomerController;
use App\Http\Controllers\Billing\CustomerPaymentController;
use App\Http\Controllers\Billing\StatementController;
use Illuminate\Support\Facades\Route;

// 06 / Customer and Billing Management
Route::prefix('billing')->name('billing.')->group(function () {
    Route::resource('customers', CustomerController::class)->except('destroy');
    Route::resource('statements', StatementController::class)->only(['index', 'store', 'show']);
    Route::resource('payments', CustomerPaymentController::class)->only(['index', 'store']);
});
