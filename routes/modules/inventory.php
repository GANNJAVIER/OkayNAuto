<?php

use Illuminate\Support\Facades\Route;

// 02 / Inventory Management
// PLACEHOLDER routes: the Inventory team replaces each Route::view() with its
// controller route, keeping the same URL and route name (the sidebar, top bar
// and dashboard link to these names).
Route::prefix('inventory')->name('inventory.')->group(function () {
    $module = ['module' => 'Inventory'];

    Route::view('/products', 'coming-soon', $module + ['page' => 'Products'])->name('products.index');
    Route::view('/products/{product}', 'coming-soon', $module + ['page' => 'Product details'])->name('products.show');
    Route::view('/categories', 'coming-soon', $module + ['page' => 'Categories'])->name('categories.index');
    Route::view('/stock-movements', 'coming-soon', $module + ['page' => 'Stock movements'])->name('movements.index');
    Route::view('/stock-counts', 'coming-soon', $module + ['page' => 'Physical counts'])->name('counts.index');
});
