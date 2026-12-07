<?php

use Illuminate\Support\Facades\Route;

// 05 / Sales Management
// PLACEHOLDER routes: the Sales team replaces each Route::view() with its
// controller route, keeping the same URL and route name.
// Register fixed paths (/sales/create, /sales/returns) before /sales/{sale}.
Route::prefix('sales')->name('sales.')->group(function () {
    $module = ['module' => 'Sales'];

    Route::view('/', 'coming-soon', $module + ['page' => 'Sales history'])->name('index');
    Route::view('/create', 'coming-soon', $module + ['page' => 'New sale'])->name('create');
    Route::view('/returns', 'coming-soon', $module + ['page' => 'Returns & exchanges'])->name('returns.index');
    Route::view('/{sale}', 'coming-soon', $module + ['page' => 'Receipt'])->name('show');
});
