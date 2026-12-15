<?php

namespace Tests\Feature\Inventory;

use App\Enums\AuditEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Backend phase 1: products, categories, stock adjustments, physical counts,
 * suppliers and supplier costs are saved in PostgreSQL. Each form: it saves,
 * it refuses bad input, the wrong role is refused, and the audit entry is written.
 */
class InventorySupplierSavingTest extends TestCase
{
    private const PRODUCT = [
        'name' => 'Brake Fluid DOT4', 'sku' => 'BRK-FLD-D4', 'category' => 'Brake Pads', 'brand' => 'Prestone',
        'unit' => 'bottle', 'cost' => 150, 'markup' => 25, 'stock' => 12, 'low_stock_level' => 4,
        'conversions' => [['unit' => 'box', 'quantity' => 12]],
    ];

    private function audit(string $action, string $reference): object
    {
        $row = DB::table('audit_logs')->where('action', $action)->where('reference', $reference)->first();
        $this->assertNotNull($row, "No audit entry \"$action\" for $reference.");

        return $row;
    }

    private function productId(string $sku): int
    {
        return (int) DB::table('products')->where('sku', $sku)->value('id');
    }

    public function test_new_product_saves_with_opening_stock_price_and_audit(): void
    {
        $this->post('/inventory/products', self::PRODUCT)->assertSessionHasNoErrors()->assertSessionHas('success', 'Brake Fluid DOT4 added.');
        $id = $this->productId('BRK-FLD-D4');

        $this->assertDatabaseHas('products', ['id' => $id, 'name' => 'Brake Fluid DOT4', 'cost' => 150, 'markup' => 25, 'stock' => 12, 'low_stock_level' => 4]);
        $this->assertDatabaseHas('product_conversions', ['product_id' => $id, 'unit' => 'box', 'quantity' => 12]);
        $this->assertDatabaseHas('product_prices', ['product_id' => $id, 'change' => 'Product added', 'cost' => 150, 'markup' => 25]);
        $this->assertDatabaseHas('stock_movements', ['product_id' => $id, 'type' => 'stock_in', 'source' => 'Opening stock', 'reference' => 'ADJ-0010', 'quantity' => 12]);
        $this->assertSame(AuditEvent::Created->value, $this->audit('Added product', 'BRK-FLD-D4')->event);

        // It shows on every screen that lists products.
        $this->withoutVite();
        $this->get('/inventory/products')->assertSee('BRK-FLD-D4');
        $this->get("/inventory/products/$id")->assertOk()->assertSee('Brake Fluid DOT4')->assertSee('ADJ-0010');
        $this->get('/inventory/stock-movements')->assertSee('ADJ-0010');
        $this->get('/sales/create')->assertSee('BRK-FLD-D4');
        $this->get('/purchasing/purchase-orders/create')->assertSee('BRK-FLD-D4');
    }

    public function test_product_without_stock_has_no_movement(): void
    {
        $this->post('/inventory/products', ['sku' => 'BRK-FLD-D3', 'stock' => 0] + self::PRODUCT)->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('stock_movements', ['product_id' => $this->productId('BRK-FLD-D3')]);
    }

    public function test_product_update_records_price_history_and_changes(): void
    {
        $before = DB::table('product_prices')->where('product_id', 3)->count();

        $this->put('/inventory/products/3', ['name' => 'Oil Filter', 'sku' => 'FLT-OIL-01', 'category' => 'Oil Filters', 'unit' => 'piece', 'cost' => 200, 'markup' => 15, 'low_stock_level' => 5])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('products', ['id' => 3, 'cost' => 200, 'markup' => 15, 'stock' => 9]);
        $this->assertSame($before + 1, DB::table('product_prices')->where('product_id', 3)->count());
        $changes = collect(json_decode($this->audit('Updated product', 'FLT-OIL-01')->changes, true))->pluck('field')->all();
        $this->assertContains('Cost', $changes);
        $this->assertNotContains('Name', $changes);

        // Saving again without changes adds no price entry.
        $this->put('/inventory/products/3', ['name' => 'Oil Filter', 'sku' => 'FLT-OIL-01', 'category' => 'Oil Filters', 'unit' => 'piece', 'cost' => 200, 'markup' => 15, 'low_stock_level' => 5]);
        $this->assertSame($before + 1, DB::table('product_prices')->where('product_id', 3)->count());
    }

    public function test_sku_is_unique_in_any_case_even_in_the_database(): void
    {
        $this->post('/inventory/products', ['sku' => 'oil-1040-1l'] + self::PRODUCT)
            ->assertSessionHasErrors(['sku' => 'Another product already uses this SKU.']);

        $this->expectException(QueryException::class);
        $this->asFixtures(fn () => DB::table('products')->insert(['sku' => 'Oil-1040-1L', 'name' => 'Copy', 'category_id' => 1, 'unit' => 'bottle', 'cost' => 1, 'markup' => 25, 'stock' => 0]));
    }

    public function test_only_the_owner_adds_or_edits_products(): void
    {
        $this->actingAs($this->user('ana.reyes'));

        $this->post('/inventory/products', self::PRODUCT)->assertForbidden();
        $this->put('/inventory/products/3', ['name' => 'X'] + self::PRODUCT)->assertForbidden();
        $this->assertDatabaseMissing('products', ['sku' => 'BRK-FLD-D4']);
    }

    public function test_category_saves_once_with_audit(): void
    {
        $this->post('/inventory/categories', ['name' => '  Clutch Kits '])->assertSessionHas('success', 'Category Clutch Kits added.');
        $this->assertDatabaseHas('categories', ['name' => 'Clutch Kits']);
        $this->audit('Added category', 'Clutch Kits');

        $this->post('/inventory/categories', ['name' => 'clutch kits'])->assertSessionHasErrors(['name' => 'This category already exists.']);
        $this->withoutVite()->get('/inventory/categories')->assertSee('Clutch Kits');
        $this->get('/inventory/products/create')->assertSee('Clutch Kits');

        // Only the owner adds categories (client decision, Dec 2026).
        foreach (['maricel', 'ana.reyes'] as $user) {
            $this->actingAs($this->user($user));
            $this->post('/inventory/categories', ['name' => 'Seat Covers'])->assertForbidden();
        }
        $this->assertDatabaseMissing('categories', ['name' => 'Seat Covers']);
    }

    public function test_adjustment_changes_stock_through_the_ledger(): void
    {
        $this->post('/inventory/stock-movements', ['product_id' => 5, 'quantity' => -2, 'notes' => 'Cracked casing'])
            ->assertSessionHas('success', 'ADJ-0010: -2 Battery NS40 Maintenance-Free (6 → 4).');

        $this->assertDatabaseHas('products', ['id' => 5, 'stock' => 4]);
        $this->assertDatabaseHas('stock_movements', ['product_id' => 5, 'type' => 'adjustment', 'reference' => 'ADJ-0010', 'quantity' => -2, 'notes' => 'Cracked casing', 'user_id' => 1]);
        $audit = $this->audit('Stock adjustment', 'ADJ-0010');
        $this->assertSame('Cracked casing', $audit->reason);
        $this->assertEquals([['field' => 'On hand', 'old' => '6', 'new' => '4']], json_decode($audit->changes, true));

        // The next one gets the next number; the list and the product page show it.
        $this->post('/inventory/stock-movements', ['product_id' => 5, 'quantity' => 1, 'notes' => 'Found'])->assertSessionHas('success', 'ADJ-0011: +1 Battery NS40 Maintenance-Free (4 → 5).');
        $this->withoutVite()->get('/inventory/stock-movements')->assertSee('ADJ-0011')->assertSee('ADJ-0012');
        $this->get('/inventory/products/5')->assertSee('ADJ-0010');
    }

    public function test_adjustment_never_takes_stock_below_zero(): void
    {
        $this->post('/inventory/stock-movements', ['product_id' => 5, 'quantity' => -7, 'notes' => 'Cracked'])->assertSessionHasErrors('quantity');
        $this->assertDatabaseHas('products', ['id' => 5, 'stock' => 6]);
        $this->assertDatabaseMissing('stock_movements', ['reference' => 'ADJ-0010']);

        // Even past the form, the database refuses it.
        $this->expectException(QueryException::class);
        $this->asFixtures(fn () => DB::table('products')->where('id', 5)->update(['stock' => -1]));
    }

    public function test_cashier_cannot_adjust_stock(): void
    {
        $this->actingAs($this->user('maricel'));

        $this->post('/inventory/stock-movements', ['product_id' => 5, 'quantity' => -1, 'notes' => 'x'])->assertForbidden();
        $this->assertDatabaseHas('products', ['id' => 5, 'stock' => 6]);
    }

    public function test_stock_ledger_is_read_only(): void
    {
        $this->expectException(QueryException::class);
        DB::table('stock_movements')->where('id', 1)->update(['quantity' => 99]);
    }

    public function test_stock_ledger_rows_cannot_be_deleted(): void
    {
        $this->expectException(QueryException::class);
        DB::table('stock_movements')->where('id', 1)->delete();
    }

    public function test_finished_count_posts_variances(): void
    {
        $this->actingAs($this->user('ana.reyes'));

        $this->post('/inventory/stock-counts', ['category' => 'Batteries', 'counted' => [5 => 3], 'action' => 'complete', 'notes' => 'Year-end count'])
            ->assertRedirect(route('inventory.counts.show', 14));

        $this->assertDatabaseHas('stock_counts', ['id' => 14, 'status' => 'completed', 'scope' => 'Batteries', 'counted_by' => 4]);
        $this->assertDatabaseHas('stock_count_lines', ['stock_count_id' => 14, 'product_id' => 5, 'recorded' => 6, 'counted' => 3]);
        $this->assertDatabaseHas('products', ['id' => 5, 'stock' => 3]);
        $this->assertDatabaseHas('stock_movements', ['product_id' => 5, 'type' => 'adjustment', 'source' => 'Physical count', 'reference' => 'PC-0014', 'quantity' => -3]);
        $this->audit('Completed physical count', 'PC-0014');

        $this->withoutVite()->get('/inventory/stock-counts')->assertSee('PC-0014');
        $this->get('/inventory/stock-counts/14')->assertSee('Year-end count');
    }

    public function test_count_in_progress_changes_no_stock(): void
    {
        $this->post('/inventory/stock-counts', ['counted' => [3 => 4], 'action' => 'draft'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('stock_counts', ['id' => 14, 'status' => 'in_progress']);
        $this->assertDatabaseHas('products', ['id' => 3, 'stock' => 9]);
        $this->assertDatabaseMissing('stock_movements', ['reference' => 'PC-0014']);
        $this->audit('Started physical count', 'PC-0014');
    }

    public function test_supplier_saves_with_agents_and_audit(): void
    {
        // Only the owner adds suppliers (client decision, Dec 2026).
        $this->actingAs($this->user('ana.reyes'));
        $this->post('/suppliers', ['name' => 'Pasig Auto Supply', 'payment_term' => 'net60', 'phone' => '09175550100'])->assertForbidden();
        $this->actingAs($this->user('owner'));

        $this->post('/suppliers', [
            'name' => 'Pasig Auto Supply', 'payment_term' => 'net60', 'phone' => '0917-555-0100', 'tin' => '123-456-789-000',
            'agents' => [['name' => 'Rico Tan', 'role' => 'Sales agent', 'phone' => '0917-555-0101'], ['name' => 'Mia Lim', 'role' => 'Billing']],
            'primary_agent' => 1,
        ])->assertSessionHasNoErrors();

        $supplier = DB::table('suppliers')->where('code', 'SUP-K')->first();
        $this->assertSame('Pasig Auto Supply', $supplier->name);
        $this->assertSame(['Rico Tan' => false, 'Mia Lim' => true], DB::table('supplier_agents')->where('supplier_id', $supplier->id)->orderBy('position')->pluck('is_primary', 'name')->all());
        $this->audit('Added supplier', 'SUP-K');

        // It shows on every screen that lists suppliers.
        $this->withoutVite();
        $this->get('/suppliers')->assertSee('Pasig Auto Supply');
        $this->get("/suppliers/{$supplier->id}")->assertOk()->assertSee('Rico Tan');
        $this->actingAs($this->user('owner'));
        $this->get('/purchasing/purchase-orders/create')->assertSee('Pasig Auto Supply');
    }

    public function test_supplier_update_and_status_are_audited(): void
    {
        $this->put('/suppliers/2', [
            'name' => 'Bayview Auto Parts Distributor', 'payment_term' => 'net60', 'phone' => '(02) 8555-0164',
            'email' => 'sales@bayview-parts.example', 'address' => '48 E. Rodriguez Jr. Ave., Quezon City', 'tin' => '004-781-302-000',
            'notes' => 'Orders by Messenger before 3 PM are delivered the next day.',
            'agents' => [['name' => 'Jerome Santos', 'role' => 'Sales agent', 'phone' => '0927-555-0119', 'messenger' => 'Jerome Santos']],
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('suppliers', ['id' => 2, 'payment_term' => 'net60']);
        $this->assertEquals([['field' => 'Payment terms', 'old' => '30 days', 'new' => '60 days']], json_decode($this->audit('Updated supplier', 'SUP-B')->changes, true));

        $this->patch('/suppliers/2/status')->assertSessionHas('success', 'Bayview Auto Parts Distributor deactivated.');
        $this->assertDatabaseHas('suppliers', ['id' => 2, 'status' => 'inactive']);
        $this->assertSame(AuditEvent::Voided->value, $this->audit('Deactivated supplier', 'SUP-B')->event);

        $this->patch('/suppliers/2/status')->assertSessionHas('success', 'Bayview Auto Parts Distributor reactivated.');
        $this->assertDatabaseHas('suppliers', ['id' => 2, 'status' => 'active']);
        $this->audit('Reactivated supplier', 'SUP-B');
    }

    public function test_cashier_cannot_change_suppliers(): void
    {
        $this->actingAs($this->user('maricel'));

        $this->post('/suppliers', ['name' => 'X', 'payment_term' => 'net30', 'phone' => '0917'])->assertForbidden();
        $this->patch('/suppliers/2/status')->assertForbidden();
        $this->post('/suppliers/1/products', ['product_id' => 7])->assertForbidden();
        $this->assertDatabaseHas('suppliers', ['id' => 2, 'status' => 'active']);
        $this->assertDatabaseCount('suppliers', 10);
    }

    public function test_supplier_products_add_and_remove_without_a_cost(): void
    {
        $this->withoutVite();

        // No cost is asked for: the product is only listed (costs come from deliveries).
        $this->post('/suppliers/1/products', ['product_id' => 7])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('supplier_products', ['supplier_id' => 1, 'product_id' => 7, 'quoted_cost' => null, 'removed_at' => null]);
        $this->assertNull($this->audit('Added product to supplier', 'SUP-A')->changes);
        $this->get('/suppliers/1')->assertSee('SPK-PLG-IR');
        $this->get('/inventory/products/7')->assertSee('Northstar')->assertSee('No delivery yet');

        // Nothing to edit: the cost route is gone.
        $this->put('/suppliers/1/products/7', ['new_cost' => 90])->assertStatus(405);

        $this->delete('/suppliers/1/products/7')->assertSessionHasNoErrors();
        $this->assertNotNull(DB::table('supplier_products')->where(['supplier_id' => 1, 'product_id' => 7])->value('removed_at'));
        $this->audit('Removed product from supplier', 'SUP-A');
        $html = $this->get('/suppliers/1')->getContent();
        preg_match('/<select id="add-product-id".*?<\/select>/s', $html, $select);
        $this->assertStringContainsString('SPK-PLG-IR', $select[0], 'A removed product can be added again.');

        // A product the supplier has delivered stays off its list once removed.
        $this->delete('/suppliers/1/products/2')->assertSessionHasNoErrors();
        $this->delete('/suppliers/1/products/2')->assertNotFound();
    }
}
