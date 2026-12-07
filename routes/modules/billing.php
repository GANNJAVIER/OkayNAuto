<?php

use Illuminate\Support\Facades\Route;

// 06 / Customer and Billing Management
// PLACEHOLDER routes: the Billing team replaces each Route::view() with its
// controller route, keeping the same URL and route name.
Route::prefix('billing')->name('billing.')->group(function () {
    $module = ['module' => 'Customers & Billing'];

    Route::view('/customers', 'coming-soon', $module + ['page' => 'Customers'])->name('customers.index');
    Route::view('/statements', 'coming-soon', $module + ['page' => 'Statements of account'])->name('statements.index');
    Route::view('/payments', 'coming-soon', $module + ['page' => 'Customer payments'])->name('payments.index');
});
