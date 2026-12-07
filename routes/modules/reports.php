<?php

use App\Http\Controllers\Report\ReportController;
use Illuminate\Support\Facades\Route;

// 07 / Reports Management
Route::prefix('reports')->name('reports.')->controller(ReportController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('/{category}', 'show')->name('show');
    Route::get('/{category}/export/{format}', 'export')
        ->whereIn('format', ['pdf', 'excel'])
        ->name('export');
});
