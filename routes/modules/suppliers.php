<?php

use Illuminate\Support\Facades\Route;

// 04 / Supplier Management
// PLACEHOLDER routes: the Suppliers team replaces each Route::view() with its
// controller route, keeping the same URL and route name.
Route::prefix('suppliers')->name('suppliers.')->group(function () {
    $module = ['module' => 'Suppliers'];

    Route::view('/', 'coming-soon', $module + ['page' => 'Supplier list'])->name('index');
    Route::view('/payables', 'coming-soon', $module + ['page' => 'Accounts payable'])->name('payables.index');
});
