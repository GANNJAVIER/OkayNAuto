<?php

use Illuminate\Support\Facades\Route;

// 07 / Reports Management
// PLACEHOLDER routes: the Reports team replaces each Route::view() with its
// controller route, keeping the same URL and route name.
Route::prefix('reports')->name('reports.')->group(function () {
    $module = ['module' => 'Reports'];

    Route::view('/', 'coming-soon', $module + ['page' => 'Reports'])->name('index');
    Route::view('/{category}', 'coming-soon', $module + ['page' => 'Report'])->name('show');
});
