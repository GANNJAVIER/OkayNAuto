<?php

use App\Http\Controllers\Billing\CustomerController;
use App\Http\Controllers\Billing\PaymentController;
use App\Http\Controllers\Billing\StatementController;
use Illuminate\Support\Facades\Route;

// 06 / Customer and Billing Management
// The sidebar and dashboard link to these route names: keep them.
Route::prefix('billing')->name('billing.')->group(function () {
    Route::resource('customers', CustomerController::class)->except(['destroy']);
    Route::post('/customers/{customer}/credit-exception', [CustomerController::class, 'creditException'])->name('customers.credit-exception');
    // Excess payments may be credited (kept as an advance) or refunded.
    Route::post('/customers/{customer}/refunds', [CustomerController::class, 'refund'])->name('customers.refund');

    Route::get('/statements', [StatementController::class, 'index'])->name('statements.index');
    Route::get('/statements/{customer}', [StatementController::class, 'show'])->name('statements.show');
    // Only the owner may correct an issued (final) statement (BR-14).
    Route::post('/statements/{customer}/corrections', [StatementController::class, 'correct'])->name('statements.correct');

    Route::resource('payments', PaymentController::class)->only(['index', 'create', 'store', 'show', 'update']);
    // Payment corrections: owner or senior staff, with a reason (kept in the audit trail).
    Route::post('/payments/{payment}/void', [PaymentController::class, 'void'])->name('payments.void');
});
