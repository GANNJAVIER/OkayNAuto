<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backend phase 4: Customers & Billing.
 *
 * Payments from trusted customers (cash or check), voided but never deleted;
 * a corrected payment keeps what it said before in customer_payment_corrections.
 * Refunds of an advance (money paid beyond what was owed). Corrections the
 * owner makes to an issued month-end statement.
 *
 * Which receipts a payment paid is not stored: Ledger works it out by
 * replaying the posted payments and refunds against the credit sales in date
 * order (oldest receipt first; an advance pays the next credit sales), so a
 * void, a correction, a cancelled sale or a return can never leave a stale
 * split behind.
 *
 * A payment's id is its OR number: payment 52 is OR-0052 (DocumentNumber).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->date('paid_on');
            $table->decimal('amount', 12, 2);
            $table->string('method', 10);
            $table->string('reference_no', 40)->nullable(); // check number
            $table->string('notes', 500)->nullable();
            $table->foreignId('received_by')->constrained('users');
            $table->timestamp('recorded_at')->useCurrent();
            $table->string('status', 10)->default('posted');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->string('void_reason', 255)->nullable();

            $table->index(['customer_id', 'paid_on']);
        });
        DB::statement("ALTER TABLE customer_payments ADD CONSTRAINT customer_payments_values CHECK (amount > 0 AND method IN ('cash', 'check') AND (method = 'cash' OR reference_no IS NOT NULL))");
        DB::statement("ALTER TABLE customer_payments ADD CONSTRAINT customer_payments_status CHECK (status = 'posted' OR (status = 'voided' AND voided_at IS NOT NULL AND void_reason IS NOT NULL))");

        Schema::create('customer_payment_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_payment_id')->constrained('customer_payments');
            $table->decimal('old_amount', 12, 2);
            $table->string('old_method', 10);
            $table->string('old_reference_no', 40)->nullable();
            $table->decimal('new_amount', 12, 2);
            $table->string('new_method', 10);
            $table->string('new_reference_no', 40)->nullable();
            $table->string('reason', 255);
            $table->foreignId('corrected_by')->constrained('users');
            $table->timestamp('corrected_at')->useCurrent();

            $table->index('customer_payment_id');
        });

        Schema::create('customer_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->date('refunded_on');
            $table->decimal('amount', 12, 2);
            $table->string('method', 10);
            $table->string('reference_no', 40)->nullable();
            $table->string('reason', 255);
            $table->foreignId('refunded_by')->constrained('users');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['customer_id', 'refunded_on']);
        });
        DB::statement("ALTER TABLE customer_refunds ADD CONSTRAINT customer_refunds_values CHECK (amount > 0 AND method IN ('cash', 'check') AND (method = 'cash' OR reference_no IS NOT NULL))");

        Schema::create('statement_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers');
            $table->char('month', 7); // "2026-11": the month-end statement corrected
            $table->string('statement_number', 30);
            $table->string('correction', 500);
            $table->string('reason', 255);
            $table->foreignId('corrected_by')->constrained('users');
            $table->timestamp('corrected_at')->useCurrent();

            $table->index(['customer_id', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('statement_corrections');
        Schema::dropIfExists('customer_refunds');
        Schema::dropIfExists('customer_payment_corrections');
        Schema::dropIfExists('customer_payments');
    }
};
