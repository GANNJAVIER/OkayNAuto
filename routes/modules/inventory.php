<?php

use App\Http\Controllers\Inventory\CategoryController;
use App\Http\Controllers\Inventory\ProductController;
use App\Http\Controllers\Inventory\StockCountController;
use App\Http\Controllers\Inventory\StockMovementController;
use Illuminate\Support\Facades\Route;

// 02 / Inventory Management
// The sidebar, top bar and dashboard link to these route names: keep them.
Route::prefix('inventory')->name('inventory.')->group(function () {
    Route::resource('products', ProductController::class)->only(['index', 'show', 'edit', 'update']);
    Route::resource('categories', CategoryController::class)->only(['index', 'store']);
    Route::resource('stock-movements', StockMovementController::class)->only(['index', 'store'])->names('movements');
    Route::resource('stock-counts', StockCountController::class)->only(['index', 'create', 'store', 'show'])
        ->names('counts')->parameters(['stock-counts' => 'count']);
});
