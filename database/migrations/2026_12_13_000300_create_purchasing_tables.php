<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backend phase 2: Purchasing and Accounts Payable.
 *
 * Purchase orders and their lines; deliveries (each accepted item is a stock-in
 * in stock_movements, each rejected one goes back with the driver) and the
 * supplier invoice that each delivery brings; payments to suppliers (voided,
 * never deleted); supplier returns of stocked items, replaced or credited.
 *
 * Ids are the document numbers: purchase order 62 is PO-0062, delivery 31 is
 * DR-0031, supplier return 4 is SRN-0004 and supplier payment 41 is PAY-0041
 * (numbers from DocumentNumber). A supplier invoice's id is its Accounts
 * Payable id (/suppliers/payables/{id}).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->date('date');
            $table->timestamp('ordered_at');
            $table->date('expected')->nullable();
            $table->string('notes', 500)->nullable();
            $table->foreignId('ordered_by')->constrained('users');
            // Cancelling an order that has not arrived, or closing the rest of one that arrived in part.
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->string('cancel_reason', 255)->nullable();

            $table->index(['supplier_id', 'date']);
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders');
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 12, 2);

            $table->unique(['purchase_order_id', 'product_id']);
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders');
            $table->timestamp('received_at');
            $table->foreignId('received_by')->constrained('users');
            $table->string('notes', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index('purchase_order_id');
            $table->index('received_at');
        });

        Schema::create('delivery_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained('deliveries');
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('accepted');
            $table->unsignedInteger('rejected')->default(0);
            $table->string('reject_reason', 20)->nullable();   // App\Enums\RejectReason
            $table->decimal('unit_cost', 12, 2);

            $table->unique(['delivery_id', 'product_id']);
        });

        // One supplier invoice per delivery: the Accounts Payable record.
        Schema::create('supplier_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->unique()->constrained('deliveries');
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->string('invoice', 40);
            $table->date('invoice_date');
            $table->decimal('amount', 12, 2);
            $table->string('adjustment_note', 120)->nullable();  // why the invoice differs from the accepted goods

            $table->index(['supplier_id', 'invoice_date']);
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_invoice_id')->constrained('supplier_invoices');
            $table->date('paid_on');
            $table->decimal('amount', 12, 2);
            $table->string('method', 20);                       // App\Enums\PaymentMethod (check only)
            $table->string('reference', 40);                    // check number
            $table->string('note', 255)->nullable();
            $table->foreignId('recorded_by')->constrained('users');
            $table->timestamp('recorded_at');
            $table->string('status', 10)->default('posted');    // posted, voided
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users');
            $table->string('void_reason', 255)->nullable();

            $table->index('supplier_invoice_id');
        });

        Schema::create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained('deliveries');
            $table->timestamp('returned_at');
            $table->foreignId('returned_by')->constrained('users');
            $table->string('resolution', 12);                   // replacement, credit
            $table->string('reason', 255);
            $table->timestamp('replaced_at')->nullable();
            $table->foreignId('replaced_by')->nullable()->constrained('users');

            $table->index('delivery_id');
        });

        Schema::create('supplier_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_return_id')->constrained('supplier_returns');
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_cost', 12, 2);                // the delivery's cost

            $table->unique(['supplier_return_id', 'product_id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE purchase_order_lines ADD CONSTRAINT purchase_order_lines_positive CHECK (quantity > 0 AND unit_cost > 0);
            ALTER TABLE delivery_lines ADD CONSTRAINT delivery_lines_quantities CHECK (accepted + rejected > 0 AND unit_cost > 0
                AND (rejected = 0 OR reject_reason IS NOT NULL));
            ALTER TABLE supplier_invoices ADD CONSTRAINT supplier_invoices_amount CHECK (amount >= 0);
            CREATE UNIQUE INDEX supplier_invoices_number_unique ON supplier_invoices (supplier_id, lower(invoice));
            ALTER TABLE supplier_payments ADD CONSTRAINT supplier_payments_amount CHECK (amount > 0);
            ALTER TABLE supplier_payments ADD CONSTRAINT supplier_payments_status CHECK (status IN ('posted', 'voided')
                AND (status = 'posted' OR (voided_at IS NOT NULL AND void_reason IS NOT NULL)));
            ALTER TABLE supplier_returns ADD CONSTRAINT supplier_returns_resolution CHECK (resolution IN ('replacement', 'credit')
                AND (replaced_at IS NULL OR resolution = 'replacement'));
            ALTER TABLE supplier_return_lines ADD CONSTRAINT supplier_return_lines_positive CHECK (quantity > 0);
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_return_lines');
        Schema::dropIfExists('supplier_returns');
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('supplier_invoices');
        Schema::dropIfExists('delivery_lines');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('purchase_order_lines');
        Schema::dropIfExists('purchase_orders');
    }
};
