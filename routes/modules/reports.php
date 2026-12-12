<?php

use App\Http\Controllers\Reports\ReportController;
use App\Services\Reports\ReportService;
use Illuminate\Support\Facades\Route;

// 07 / Reports Management
Route::prefix('reports')->name('reports.')->controller(ReportController::class)->group(function () {
    $categories = array_keys(ReportService::CATEGORIES);

    Route::get('/', 'index')->name('index');
    Route::get('/{category}/export', 'export')->name('export')->whereIn('category', $categories);
    Route::get('/{category}', 'show')->name('show')->whereIn('category', $categories);
});
