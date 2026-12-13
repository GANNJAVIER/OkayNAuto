<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backend phase 3: Sales and trusted customers.
 *
 * Trusted (credit) customers, approved by the owner, with no credit limit; a
 * customer with an overdue receipt is on credit hold, and the owner may allow
 * one credit sale anyway (credit_exception_*). Sales and their lines: each
 * line keeps its unit price and unit cost of the moment of the sale, and how
 * many were handed over (released); the rest is pending until stock arrives,
 * and each later hand-over is a sale_releases row. Sales are never deleted: a
 * cancellation is requested and the owner approves or rejects it. Returns and
 * exchanges are made against a sale.
 *
 * Ids are the document numbers: sale 167 is SR-0167 and return 13 is RT-0013
 * (numbers from DocumentNumber). Stock changes go through stock_movements
 * (StockLedger), never straight to products.stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('contact_person', 80)->nullable();
            $table->string('phone', 30);
            $table->string('address', 255)->nullable();
            $table->string('notes', 500)->nullable();
            // Only owner-approved customers buy on credit. approved_by is the owner
            // when they added the customer; null when staff confirmed the owner's approval.
            $table->date('approved_on');
            $table->foreignId('approved_by')->nullable()->constrained('users');
            $table->foreignId('added_by')->nullable()->constrained('users');
            // The owner let a customer on credit hold buy on credit once more; the next credit sale uses it up.
            $table->timestamp('credit_exception_at')->nullable();
            $table->foreignId('credit_exception_by')->nullable()->constrained('users');
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX customers_name_unique ON customers (lower(name))');

        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->timestamp('sold_at');
            $table->foreignId('customer_id')->nullable()->constrained('customers'); // null: walk-in
            $table->string('payment_type', 10);
            $table->foreignId('cashier_id')->constrained('users');
            $table->decimal('tendered', 12, 2)->nullable(); // cash handed over
            $table->decimal('discount', 12, 2)->default(0);
            $table->string('discount_reason', 120)->nullable();
            $table->foreignId('discount_approved_by')->nullable()->constrained('users');
            // Cancellation: requested by staff, decided by the owner (approved true/false).
            $table->timestamp('cancel_requested_at')->nullable();
            $table->foreignId('cancel_requested_by')->nullable()->constrained('users');
            $table->string('cancel_reason', 255)->nullable();
            $table->timestamp('cancel_decided_at')->nullable();
            $table->foreignId('cancel_decided_by')->nullable()->constrained('users');
            $table->boolean('cancel_approved')->nullable();
            $table->string('cancel_decision_reason', 255)->nullable();

            $table->index('sold_at');
            $table->index(['customer_id', 'sold_at']);
        });
        DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_payment_type CHECK (payment_type IN ('cash', 'credit'))");
        DB::statement("ALTER TABLE sales ADD CONSTRAINT sales_credit_has_customer CHECK (payment_type = 'cash' OR customer_id IS NOT NULL)");
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_discount_reason CHECK (discount >= 0 AND (discount = 0 OR discount_reason IS NOT NULL))');
        DB::statement('ALTER TABLE sales ADD CONSTRAINT sales_cancel_decided CHECK (cancel_decided_at IS NULL OR (cancel_requested_at IS NOT NULL AND cancel_approved IS NOT NULL))');

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales');
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2); // the price when sold, never today's
            $table->decimal('unit_cost', 12, 2);  // the cost when sold, for profit
            $table->unsignedInteger('released');  // handed over; quantity - released is pending

            $table->unique(['sale_id', 'product_id']);
            $table->index('product_id');
        });
        DB::statement('ALTER TABLE sale_items ADD CONSTRAINT sale_items_amounts CHECK (quantity > 0 AND unit_price >= 0 AND unit_cost >= 0 AND released <= quantity)');

        Schema::create('sale_releases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales');
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('quantity');
            $table->timestamp('released_at');
            $table->foreignId('released_by')->constrained('users');

            $table->index('sale_id');
        });
        DB::statement('ALTER TABLE sale_releases ADD CONSTRAINT sale_releases_quantity CHECK (quantity > 0)');

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained('sales');
            $table->timestamp('returned_at');
            $table->foreignId('processed_by')->constrained('users');
            $table->string('reason', 255);
            $table->boolean('owner_approved')->default(false); // after the return period

            $table->index('sale_id');
            $table->index('returned_at');
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_return_id')->constrained('sale_returns');
            $table->foreignId('product_id')->constrained('products');
            $table->unsignedInteger('quantity');
            $table->string('condition', 10);
            $table->string('resolution', 10);

            $table->unique(['sale_return_id', 'product_id']);
        });
        DB::statement("ALTER TABLE sale_return_items ADD CONSTRAINT sale_return_items_values CHECK (quantity > 0 AND condition IN ('sellable', 'damaged') AND resolution IN ('refund', 'exchange'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_return_items');
        Schema::dropIfExists('sale_returns');
        Schema::dropIfExists('sale_releases');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
        Schema::dropIfExists('customers');
    }
};
