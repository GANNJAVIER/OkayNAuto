<?php

use App\Http\Controllers\Billing\CustomerController;
use App\Http\Controllers\Billing\PaymentController;
use App\Http\Controllers\Billing\StatementController;
use Illuminate\Support\Facades\Route;

// 06 / Customer and Billing Management
// The sidebar and dashboard link to these route names: keep them.
// Customers, SOAs and payments need billing_payments; corrections, refunds and
// credit-hold exceptions have their own permissions.
Route::prefix('billing')->name('billing.')->group(function () {
    Route::middleware('can:billing_payments')->group(function () {
        Route::resource('customers', CustomerController::class)->only(['create', 'store', 'edit', 'update']);
        Route::get('/statements', [StatementController::class, 'index'])->name('statements.index');
        Route::get('/statements/{customer}', [StatementController::class, 'show'])->name('statements.show');
        Route::resource('payments', PaymentController::class)->only(['create', 'store']);
    });
    // Read by whoever records payments and by whoever corrects them (billing_view),
    // e.g. a cashier correcting a payment taken at the counter.
    Route::middleware('can:billing_view')->group(function () {
        Route::resource('customers', CustomerController::class)->only(['index', 'show']);
        Route::resource('payments', PaymentController::class)->only(['index', 'show']);
    });

    // Owner only: credit for a customer on hold.
    Route::post('/customers/{customer}/credit-exception', [CustomerController::class, 'creditException'])
        ->middleware('can:billing_credit_hold')->name('customers.credit-exception');
    // Only the owner may correct an issued (final) statement (BR-14).
    Route::post('/statements/{customer}/corrections', [StatementController::class, 'correct'])
        ->middleware('can:billing_correct')->name('statements.correct');

    // Payment corrections: owner or senior staff, with a reason (kept in the audit trail).
    // Excess payments may be credited (kept as an advance) or refunded.
    Route::middleware('can:billing_payment_correct')->group(function () {
        Route::post('/customers/{customer}/refunds', [CustomerController::class, 'refund'])->name('customers.refund');
        Route::put('/payments/{payment}', [PaymentController::class, 'update'])->name('payments.update');
        Route::post('/payments/{payment}/void', [PaymentController::class, 'void'])->name('payments.void');
    });
});
