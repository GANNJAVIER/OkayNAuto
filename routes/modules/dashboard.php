<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// 01 / Dashboard
Route::get('/dashboard', DashboardController::class)->name('dashboard');
