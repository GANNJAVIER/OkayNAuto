<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1: Inventory and Suppliers. Categories, products (with their packs and
 * price history), the stock ledger, physical counts, suppliers with their
 * agents, and what each supplier sells (quotes).
 *
 * Amounts are numeric(12,2), never floats. Nothing here is deleted: products
 * and suppliers are kept, stock changes only through stock_movements.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX categories_name_unique ON categories (lower(name))');

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 40);
            $table->string('name', 120);
            $table->foreignId('category_id')->constrained('categories');
            $table->string('brand', 60)->nullable();
            $table->string('unit', 20);
            $table->decimal('cost', 12, 2);
            $table->unsignedSmallInteger('markup');           // percent; price = cost + markup, rounded to ₱5
            // On hand, in the product's own unit. Changed only together with a
            // stock_movements row (App\Services\Inventory\StockLedger), never typed in.
            $table->integer('stock')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();

            $table->index('category_id');
        });
        DB::statement('CREATE UNIQUE INDEX products_sku_unique ON products (lower(sku))');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_stock_not_negative CHECK (stock >= 0)');
        DB::statement('ALTER TABLE products ADD CONSTRAINT products_cost_not_negative CHECK (cost >= 0)');

        // Packs a product also comes in: 1 box = 12 bottles.
        Schema::create('product_conversions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->string('unit', 20);
            $table->unsignedInteger('quantity');
        });

        // Every cost or markup change and the selling price it gave (newest is current).
        Schema::create('product_prices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->timestamp('at');
            $table->string('change', 40);                     // Product added, Cost changed…
            $table->string('note', 255)->nullable();
            $table->decimal('cost', 12, 2);
            $table->unsignedSmallInteger('markup');
            $table->decimal('price', 12, 2);
            $table->foreignId('user_id')->nullable()->constrained('users');

            $table->index(['product_id', 'at']);
        });

        // The stock ledger: one row per change to a product's quantity on hand.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products');
            $table->timestamp('at');
            $table->string('type', 20);                       // App\Enums\MovementType
            $table->string('source', 40);                     // Sale, Delivery, Adjustment, Physical count…
            $table->string('reference', 40);                  // SR-0154, DR-0031, ADJ-0009, PC-0012
            $table->integer('quantity');                      // + in, - out
            $table->decimal('unit_cost', 12, 2)->nullable();  // the cost of these items, for FIFO or average costing
            $table->string('notes', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');

            $table->index(['product_id', 'at']);
            $table->index('at');
            $table->index('reference');
        });
        DB::statement('ALTER TABLE stock_movements ADD CONSTRAINT stock_movements_quantity_not_zero CHECK (quantity <> 0)');
        // A ledger row is never changed or deleted: a mistake is corrected by a new row.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION stock_movements_read_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                RAISE EXCEPTION 'Stock movements cannot be changed or deleted.';
            END;
            $$;
            CREATE TRIGGER stock_movements_read_only BEFORE UPDATE OR DELETE ON stock_movements
                FOR EACH ROW EXECUTE FUNCTION stock_movements_read_only();
        SQL);

        // Physical counts. The id is the PC- number (PC-0013 is id 13).
        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('scope', 120);                     // a category, or All products
            $table->foreignId('counted_by')->constrained('users');
            $table->string('status', 20);                     // App\Enums\CountStatus
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('notes', 255)->nullable();
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained('stock_counts');
            $table->foreignId('product_id')->constrained('products');
            $table->integer('recorded');                      // the stock when the count started or finished
            $table->integer('counted')->nullable();           // null: not counted yet
            $table->decimal('unit_cost', 12, 2);              // the cost then, for the variance value
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();             // SUP-A, SUP-B…
            $table->string('name', 120);
            $table->string('payment_term', 10);               // App\Enums\PaymentTerm
            $table->string('status', 10);                     // App\Enums\SupplierStatus
            $table->string('phone', 30);
            $table->string('email', 120)->nullable();
            $table->string('address', 255)->nullable();
            $table->string('tin', 20)->nullable();
            $table->date('since');
            $table->string('notes', 500)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamps();
        });

        Schema::create('supplier_agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->string('name', 80);
            $table->string('role', 60)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('messenger', 80)->nullable();
            $table->boolean('is_primary')->default(false);
            $table->unsignedSmallInteger('position')->default(0);
        });

        // What a supplier sells beyond what it has delivered: its latest quote, or
        // a product taken off its list (removed_at). Deliveries give the other costs.
        Schema::create('supplier_products', function (Blueprint $table) {
            $table->foreignId('supplier_id')->constrained('suppliers');
            $table->foreignId('product_id')->constrained('products');
            $table->decimal('quoted_cost', 12, 2)->nullable();
            $table->date('quoted_on')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users');
            $table->timestamp('updated_at')->nullable();

            $table->primary(['supplier_id', 'product_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_products');
        Schema::dropIfExists('supplier_agents');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('stock_count_lines');
        Schema::dropIfExists('stock_counts');
        DB::unprepared('DROP TRIGGER IF EXISTS stock_movements_read_only ON stock_movements; DROP FUNCTION IF EXISTS stock_movements_read_only();');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('product_prices');
        Schema::dropIfExists('product_conversions');
        Schema::dropIfExists('products');
        Schema::dropIfExists('categories');
    }
};
