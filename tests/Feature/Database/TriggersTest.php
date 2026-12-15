<?php

namespace Tests\Feature\Database;

use App\Enums\MovementType;
use App\Services\Inventory\StockLedger;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The triggers of the 2026_12_15_000200_create_triggers migration: stock and
 * low-stock alerts, date and status guards, and the audit of changes made
 * directly in the database.
 */
class TriggersTest extends TestCase
{
    public function test_a_stock_movement_changes_the_stock_and_fills_in_its_cost(): void
    {
        // Engine oil: 48 in stock at ₱240.00.
        $this->asFixtures(fn () => DB::table('stock_movements')->insert([
            'product_id' => 1, 'type' => 'adjustment', 'source' => 'Adjustment', 'reference' => 'ADJ-9001', 'quantity' => -3,
        ]));

        $movement = DB::table('stock_movements')->where('reference', 'ADJ-9001')->first();
        $this->assertSame(45, DB::table('products')->where('id', 1)->value('stock'));
        $this->assertEquals(240, $movement->unit_cost);
        $this->assertNotNull($movement->at);
    }

    public function test_the_database_refuses_stock_below_zero_even_without_the_app(): void
    {
        $this->assertRefused(DB::connection(), fn () => $this->asFixtures(fn () => DB::table('stock_movements')->insert([
            'product_id' => 1, 'type' => 'adjustment', 'source' => 'Adjustment', 'reference' => 'ADJ-9002', 'quantity' => -49,
        ])), 'Only 48 in stock: the stock cannot go below zero.');
        $this->assertSame(48, DB::table('products')->where('id', 1)->value('stock'));
    }

    public function test_low_stock_raises_one_alert_and_restocking_resolves_it(): void
    {
        DB::transaction(fn () => StockLedger::post(1, MovementType::Adjustment, 'Adjustment', 'ADJ-9003', -43));
        DB::transaction(fn () => StockLedger::post(1, MovementType::Adjustment, 'Adjustment', 'ADJ-9004', -1));

        $alert = DB::table('stock_alerts')->where('product_id', 1)->sole();
        $this->assertSame(5, $alert->stock);
        $this->assertSame(5, $alert->low_stock_level);
        $this->assertNull($alert->resolved_at);
        $this->assertSame(DB::table('stock_movements')->where('reference', 'ADJ-9003')->value('id'), $alert->stock_movement_id);

        DB::transaction(fn () => StockLedger::post(1, MovementType::Adjustment, 'Adjustment', 'ADJ-9005', 20));
        $this->assertNotNull(DB::table('stock_alerts')->where('product_id', 1)->value('resolved_at'));
        $this->assertSame(0, DB::table('stock_alerts')->where('product_id', 1)->whereNull('resolved_at')->count());
    }

    public function test_the_low_stock_level_is_the_products_own(): void
    {
        // FR-INV-10: the product's level counts, not the shop-wide default in Settings.
        $this->asFixtures(function () {
            DB::table('settings')->where('section', 'inventory')
                ->update(['values' => DB::raw("jsonb_set(values, '{low_stock_default}', '1')")]);
            DB::table('products')->where('id', 1)->update(['low_stock_level' => 50]);
        });

        DB::transaction(fn () => StockLedger::post(1, MovementType::Adjustment, 'Adjustment', 'ADJ-9006', -1));
        $this->assertSame(50, DB::table('stock_alerts')->where('product_id', 1)->value('low_stock_level'));
    }

    public function test_the_owner_changing_a_level_raises_or_clears_the_alert_at_once(): void
    {
        $this->actingAs($this->user('owner'));
        $product = DB::table('products')->where('id', 3)->first();
        $form = ['name' => $product->name, 'sku' => $product->sku, 'category' => DB::table('categories')->where('id', $product->category_id)->value('name'),
            'brand' => $product->brand, 'unit' => $product->unit, 'cost' => $product->cost, 'markup' => $product->markup];

        $this->put('/inventory/products/3', ['low_stock_level' => $product->stock + 10] + $form)->assertSessionHasNoErrors();
        $alert = DB::table('stock_alerts')->where('product_id', 3)->whereNull('resolved_at')->sole();
        $this->assertSame($product->stock + 10, $alert->low_stock_level);
        $this->assertNull($alert->stock_movement_id);
        $this->get('/inventory/products/3')->assertSee('Low stock');
        $this->assertSame('Low-stock level', collect(json_decode(DB::table('audit_logs')->where('action', 'Updated product')->orderByDesc('id')->value('changes'), true))->last()['field']);

        $this->put('/inventory/products/3', ['low_stock_level' => 0] + $form)->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('stock_alerts')->where('product_id', 3)->whereNull('resolved_at')->count());

        // The procedure itself refuses a bad level, and only the owner may set it.
        $this->put('/inventory/products/3', ['low_stock_level' => -1] + $form)->assertSessionHasErrors('low_stock_level');
        $this->actingAs($this->user('ana.reyes'));
        $this->put('/inventory/products/3', ['low_stock_level' => 3] + $form)->assertForbidden();
    }

    public function test_dates_cannot_be_in_the_future(): void
    {
        $this->assertRefused(DB::connection(), fn () => $this->asFixtures(fn () => DB::table('customer_payments')->insert([
            'customer_id' => 1, 'paid_on' => $this->databaseNow()->addDay()->toDateString(), 'amount' => 100, 'method' => 'cash', 'received_by' => 1,
        ])), 'cannot be in the future');
        $this->assertRefused(DB::connection(), fn () => $this->asFixtures(fn () => DB::table('sales')->where('id', 160)->update(['sold_at' => $this->databaseNow()->addHour()])),
            'A sale cannot be dated in the future');
        $this->assertRefused(DB::connection(), fn () => $this->asFixtures(fn () => DB::table('deliveries')->insert([
            'purchase_order_id' => 45, 'received_at' => $this->databaseNow()->addDay(), 'received_by' => 1,
        ])), 'A delivery cannot be received in the future');
    }

    public function test_voided_payments_and_cancelled_sales_are_final_even_for_the_owner(): void
    {
        // As the owner of the tables, e.g. in pgAdmin: the trigger still refuses.
        $owner = DB::connection('pgsql_owner');
        $this->assertRefused($owner, fn () => $owner->table('supplier_payments')->where('id', 39)->update(['status' => 'posted']),
            'Payment PAY-0039 is voided and cannot be changed.');
        $this->assertRefused($owner, fn () => $owner->table('sales')->where('id', 152)->update(['discount' => 0]),
            'Sale SR-0152 is cancelled and cannot be changed.');
    }

    public function test_a_change_made_directly_in_the_database_is_audited(): void
    {
        $owner = DB::connection('pgsql_owner');
        $owner->beginTransaction();
        try {
            $owner->statement("SET LOCAL application_name = 'pgAdmin 4 - CONN:1'");
            $owner->table('products')->where('id', 1)->update(['cost' => 199.5, 'updated_at' => now()]);

            $entry = $owner->table('audit_logs')->where('module', 'Database')->sole();
            $this->assertSame('security', $entry->event);
            $this->assertNull($entry->user_id);
            $this->assertSame('Changed products directly in the database', $entry->action);
            $this->assertSame('products #1', $entry->reference);
            $this->assertStringContainsString('not through the website', $entry->description);
            $this->assertSame('pgAdmin 4 - CONN:1', $entry->device);
            $this->assertEquals([['field' => 'cost', 'old' => '240.00', 'new' => '199.50']], json_decode($entry->changes, true));
        } finally {
            $owner->rollBack();
        }
    }

    public function test_the_websites_own_changes_are_not_audited_twice(): void
    {
        // settings is a monitored table; the website saves it and writes its own entry.
        $this->put('/admin/settings/inventory', ['low_stock_default' => 8, 'count_reminder_days' => 30])->assertSessionHasNoErrors();

        $this->assertSame(8, DB::table('settings')->where('section', 'inventory')->value(DB::raw("(values->>'low_stock_default')::int")));
        $this->assertDatabaseHas('audit_logs', ['action' => 'Changed inventory settings']);
        $this->assertSame(0, DB::table('audit_logs')->where('module', 'Database')->count());
    }

    public function test_the_audit_trail_shows_direct_changes(): void
    {
        // The same row the trigger writes (it is rolled back on the owner's connection above, so add it here).
        $id = $this->asFixtures(fn () => DB::table('audit_logs')->insertGetId([
            'at' => now(), 'user_id' => null, 'module' => 'Database', 'event' => 'security',
            'action' => 'Changed products directly in the database', 'reference' => 'products #1',
            'description' => 'UPDATE on products by database login okaynauto (pgAdmin 4), not through the website.',
            'changes' => json_encode([['field' => 'cost', 'old' => '240.00', 'new' => '199.50']]), 'device' => 'pgAdmin 4',
        ]));

        $this->get('/admin/audit-logs?module=Database')->assertOk()->assertSee('Changed products directly in the database');
        $this->get("/admin/audit-logs/$id")->assertOk()->assertSee('not through the website')->assertSeeInOrder(['240.00', '199.50']);
    }

    public function test_trigger_functions_cannot_be_called_by_the_website(): void
    {
        foreach (['stock_movement_apply()', 'payment_guard()', 'audit_direct_change()'] as $function) {
            $this->assertFalse((bool) DB::selectOne("SELECT has_function_privilege('okaynauto_web', ?, 'EXECUTE') AS ok", [$function])->ok, $function);
        }
    }

    private function assertRefused(Connection $connection, callable $write, string $error): void
    {
        $connection->beginTransaction();
        try {
            $write();
            $this->fail('The database accepted it.');
        } catch (QueryException $e) {
            $this->assertStringContainsString($error, $e->getMessage());
        } finally {
            $connection->rollBack();
        }
    }
}
