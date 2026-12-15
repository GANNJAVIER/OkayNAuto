<?php

use App\Http\Controllers\Inventory\CategoryController;
use App\Http\Controllers\Inventory\ProductController;
use App\Http\Controllers\Inventory\StockCountController;
use App\Http\Controllers\Inventory\StockMovementController;
use Illuminate\Support\Facades\Route;

// 02 / Inventory Management
// The sidebar, top bar and dashboard link to these route names: keep them.
// Viewing needs inventory_view; stock changes need inventory_stock. A product's
// selling price is set from its cost and markup, so adding or editing a product
// needs inventory_costs (owner only).
Route::prefix('inventory')->name('inventory.')->group(function () {
    Route::middleware('can:inventory_view')->group(function () {
        Route::resource('products', ProductController::class)->only(['index', 'show']);
        Route::resource('categories', CategoryController::class)->only(['index']);
        Route::resource('stock-movements', StockMovementController::class)->only(['index'])->names('movements');
        Route::resource('stock-counts', StockCountController::class)->only(['index', 'show'])
            ->names('counts')->parameters(['stock-counts' => 'count']);
    });

    Route::resource('products', ProductController::class)->only(['create', 'store', 'edit', 'update'])
        ->middleware('can:inventory_costs');

    // Only the owner adds categories (client decision, Dec 2026).
    Route::resource('categories', CategoryController::class)->only(['store'])->middleware('can:inventory_categories');

    Route::middleware('can:inventory_stock')->group(function () {
        Route::resource('stock-movements', StockMovementController::class)->only(['store'])->names('movements');
        Route::resource('stock-counts', StockCountController::class)->only(['create', 'store'])
            ->names('counts')->parameters(['stock-counts' => 'count']);
    });
});
