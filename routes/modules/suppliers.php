<?php

use App\Http\Controllers\Supplier\PayableController;
use App\Http\Controllers\Supplier\SupplierController;
use Illuminate\Support\Facades\Route;

// 04 / Supplier Management
// Fixed paths (payables) are registered before the {supplier} wildcard.
Route::get('/suppliers/payables', [PayableController::class, 'index'])->name('suppliers.payables.index');
Route::post('/suppliers/payables/{payable}/pay', [PayableController::class, 'pay'])->name('suppliers.payables.pay');

Route::resource('suppliers', SupplierController::class)->except('destroy');
