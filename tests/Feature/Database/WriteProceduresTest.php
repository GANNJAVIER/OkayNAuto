<?php

namespace Tests\Feature\Database;

use App\Support\Procedure;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * The stored procedures every write goes through
 * (2026_12_15_000500_create_write_procedures.php): the website's roles can only
 * read the tables, each role runs only the procedures of its job, and the
 * procedures validate, refuse in words and save all or nothing.
 */
class WriteProceduresTest extends TestCase
{
    private const ROLES = ['okn_app', 'okn_owner', 'okn_cashier', 'okn_inventory_billing', 'okaynauto_web'];

    public function test_the_website_can_only_read_the_tables(): void
    {
        $tables = collect(DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'"))->pluck('tablename');
        $this->assertGreaterThan(30, $tables->count());

        foreach (self::ROLES as $role) {
            $writable = $tables->filter(fn ($table) => DB::selectOne(
                "SELECT has_table_privilege(?, ?, 'INSERT, UPDATE, DELETE, TRUNCATE') AS ok", [$role, "public.$table"])->ok);
            $this->assertSame([], $writable->values()->all(), "$role can write to these tables");
            $this->assertTrue((bool) DB::selectOne("SELECT has_table_privilege(?, 'public.sales', 'SELECT') AS ok", [$role])->ok, "$role reads");
        }

        $this->expectException(QueryException::class);
        DB::table('categories')->insert(['name' => 'Written directly']);
    }

    public function test_every_procedure_runs_with_a_fixed_search_path_and_is_not_public(): void
    {
        $routines = collect(DB::select("
            SELECT p.oid::regprocedure::text AS name, p.prosecdef AS definer, p.proconfig::text AS config,
                   has_function_privilege('public', p.oid, 'EXECUTE') AS public_runs
            FROM pg_proc p WHERE p.pronamespace = 'public'::regnamespace AND p.prokind = 'p'"));
        $this->assertGreaterThan(40, $routines->count());

        foreach ($routines as $routine) {
            $this->assertFalse($routine->public_runs, "$routine->name is open to everyone");
            if (! str_starts_with($routine->name, 'generate_sales_history') && ! str_starts_with($routine->name, 'remove_sales_history')) {
                $this->assertTrue($routine->definer, "$routine->name is not SECURITY DEFINER");
                $this->assertStringContainsString('search_path=public, pg_temp', (string) $routine->config, $routine->name);
            }
        }
    }

    public function test_each_role_runs_only_the_procedures_of_its_job(): void
    {
        $can = fn (string $role, string $routine) => (bool) DB::selectOne("SELECT has_function_privilege(?, ?, 'EXECUTE') AS ok", [$role, $routine])->ok;

        foreach (['user_unlock(bigint, bigint)', 'setting_save(bigint, text, jsonb)', 'sale_cancel_decide(bigint, bigint, boolean, text)',
            'statement_correction_add(bigint, bigint, text, text, text, text)', 'customer_credit_exception_allow(bigint, bigint)',
            'product_add(bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, integer, bigint)',
            'product_change(bigint, bigint, text, text, bigint, text, text, numeric, integer, numeric, jsonb, integer, text, text)'] as $ownerOnly) {
            $this->assertTrue($can('okn_owner', $ownerOnly), $ownerOnly);
            $this->assertFalse($can('okn_cashier', $ownerOnly), $ownerOnly);
            $this->assertFalse($can('okn_inventory_billing', $ownerOnly), $ownerOnly);
        }
        foreach (['sale_add(bigint, bigint, text, bigint, jsonb, numeric, numeric, text, bigint, boolean)', 'stock_post(bigint, bigint, text, text, text, integer, numeric, text)'] as $staff) {
            $this->assertTrue($can('okn_cashier', $staff), $staff);
            $this->assertFalse($can('okn_app', $staff), "$staff before signing in");
        }
        // Before signing in: only the sign-in procedures.
        $this->assertTrue($can('okn_app', 'user_sign_in_failed(bigint, integer, boolean, integer)'));

        $this->actingAs($this->user('maricel'));
        try {
            Procedure::call('user_unlock', ['actor' => 2, 'id' => 3]);
            $this->fail('A cashier ran an owner-only procedure.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('permission denied for procedure user_unlock', $e->getMessage());
        }
    }

    public function test_a_refusal_comes_back_as_a_form_error_and_nothing_is_saved(): void
    {
        $this->actingAs($this->user('maricel'));
        $sales = DB::table('sales')->count();
        $line = ['product_id' => 1, 'quantity' => 1, 'unit_price' => 300, 'unit_cost' => 240, 'released' => 1];
        $sale = ['actor' => 2, 'id' => 9001, 'payment_type' => 'cash', 'customer_id' => null, 'lines' => [$line], 'tendered' => 1000];

        $this->assertRefused(fn () => Procedure::call('sale_add', ['discount' => 300, 'discount_reason' => 'Too much'] + $sale),
            'discount', 'The discount must be less than the subtotal of ₱300.00.');
        $this->assertRefused(fn () => Procedure::call('sale_add', ['tendered' => 100] + $sale),
            'tendered', 'The amount received is less than the total of ₱300.00.');
        $this->assertRefused(fn () => Procedure::call('sale_add', ['payment_type' => 'credit'] + $sale),
            'customer_id', 'A credit sale needs a trusted customer.');
        // The sale row is written, then its lines fail (a product twice): all of it is undone.
        $this->assertRefused(fn () => Procedure::call('sale_add', ['lines' => [$line, $line]] + $sale),
            'items', 'A product is on the sale twice: change its quantity instead.');
        $this->assertSame($sales, DB::table('sales')->count());

        // An inactive account (Liza) cannot act, even through a procedure.
        $this->assertRefused(fn () => Procedure::call('sale_add', ['actor' => 6] + $sale), 'form', 'Your account is not active: sign in again.');

        Procedure::call('sale_add', $sale);
        $this->assertSame($sales + 1, DB::table('sales')->count());
        $this->assertEquals(300, DB::table('sales')->where('id', 9001)->value('subtotal'));
    }

    public function test_the_database_s_own_errors_are_answered_in_words(): void
    {
        $this->actingAs($this->user('ana.reyes'));
        $name = DB::table('categories')->value('name');
        $this->assertRefused(fn () => Procedure::call('category_add', ['actor' => 4, 'name' => mb_strtoupper($name)], 'name'),
            'name', 'This category already exists.');

        // A cost changes only with a delivery at that cost.
        $line = DB::table('delivery_lines')->where('accepted', '>', 0)->first();
        $this->assertRefused(fn () => Procedure::call('product_delivered_cost', [
            'actor' => 4, 'delivery_id' => $line->delivery_id, 'product_id' => $line->product_id, 'cost' => $line->unit_cost + 1,
            'price' => 9999, 'note' => 'x', 'old_cost' => null,
        ]), 'form', "A product's cost changes only with a delivery at that cost.");
    }

    public function test_a_row_lock_holds_for_the_save(): void
    {
        $this->actingAs($this->user('maricel'));
        DB::transaction(function () {
            Procedure::call('row_lock', ['table' => 'products', 'ids' => [4, 1]]);
            $locked = DB::select("SELECT count(*) AS n FROM pg_locks WHERE locktype = 'transactionid' AND pid = pg_backend_pid()");
            $this->assertNotEmpty($locked);
        });
        $this->assertRefused(fn () => Procedure::call('row_lock', ['table' => 'audit_logs', 'ids' => [1]]), 'form', 'Rows of audit_logs cannot be locked.');
    }

    private function assertRefused(callable $call, string $field, string $message): void
    {
        try {
            DB::transaction($call);
            $this->fail("Not refused: $message");
        } catch (ValidationException $e) {
            $this->assertSame([$field => [$message]], $e->errors());
        }
    }
}
