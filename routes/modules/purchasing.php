<?php

use Illuminate\Support\Facades\Route;

// 03 / Purchasing Management
// PLACEHOLDER routes: the Purchasing team replaces each Route::view() with its
// controller route, keeping the same URL and route name.
Route::prefix('purchasing')->name('purchasing.')->group(function () {
    $module = ['module' => 'Purchasing'];

    Route::view('/purchase-orders', 'coming-soon', $module + ['page' => 'Purchase orders'])->name('orders.index');
    Route::view('/purchase-orders/create', 'coming-soon', $module + ['page' => 'New purchase order'])->name('orders.create');
    Route::view('/deliveries', 'coming-soon', $module + ['page' => 'Deliveries'])->name('deliveries.index');
    Route::view('/supplier-returns', 'coming-soon', $module + ['page' => 'Supplier returns'])->name('returns.index');
});
