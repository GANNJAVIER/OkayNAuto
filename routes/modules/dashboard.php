<?php

use App\Http\Controllers\Dashboard\DashboardController;
use Illuminate\Support\Facades\Route;

// 01 / Dashboard
Route::get('/dashboard', DashboardController::class)->name('dashboard');
