<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * generate_sales_history(): generate_series() receipts that fit the existing
 * data and change nothing that is already there. Run small here, and rolled
 * back; php artisan okaynauto:generate-history loads the 1,000,000.
 */
class SalesHistoryGeneratorTest extends TestCase
{
    public function test_it_makes_realistic_receipts_that_fit_the_existing_data(): void
    {
        $owner = DB::connection('pgsql_owner');
        $stockBefore = $owner->table('products')->orderBy('id')->pluck('stock', 'id')->all();
        $salesBefore = $owner->table('sales')->count();

        $owner->beginTransaction();
        try {
            $owner->statement("CALL generate_sales_history(p_total => 3000, p_from => DATE '2024-01-01')");

            $generated = $owner->table('sales')->where('id', '>=', 1000001);
            $this->assertSame(3000, (clone $generated)->count());
            $this->assertSame($salesBefore + 3000, $owner->table('sales')->count());
            $this->assertSame(1000001, (int) (clone $generated)->min('id'));
            $this->assertSame(1003000, (int) (clone $generated)->max('id'));

            $span = $owner->selectOne('SELECT min(sold_at) AS first, max(sold_at) AS last FROM sales WHERE id >= 1000001');
            $this->assertGreaterThanOrEqual('2024-01-01', $span->first);
            $this->assertLessThanOrEqual($this->databaseNow()->toDateTimeString(), $span->last);
            $this->assertGreaterThanOrEqual($this->databaseNow()->subMonth()->toDateString(), $span->last, 'it runs up to today');

            // Store hours (Mon–Sat 7 AM–3 PM, Sun 7 AM–12 NN), closed on New Year's Day and Christmas, ids follow time.
            $this->assertSame(0, $owner->table('sales')->where('id', '>=', 1000001)
                ->where(fn ($q) => $q->whereRaw("sold_at::time < time '07:00' OR sold_at::time >= CASE WHEN extract(isodow FROM sold_at) = 7 THEN time '12:00' ELSE time '15:00' END")
                    ->orWhereRaw("to_char(sold_at, 'MM-DD') IN ('01-01', '12-25')"))->count());
            $this->assertSame(0, $owner->selectOne('SELECT count(*) AS n FROM (SELECT sold_at < lag(sold_at) OVER (ORDER BY id) AS back
                FROM sales WHERE id >= 1000001) x WHERE back')->n);

            // Every receipt has 1 to 3 lines priced by the app's rule (multiples of ₱5, above cost).
            $this->assertSame(0, $owner->selectOne('SELECT count(*) AS n FROM sales s WHERE s.id >= 1000001
                AND (SELECT count(*) FROM sale_items i WHERE i.sale_id = s.id) NOT BETWEEN 1 AND 3')->n);
            $this->assertSame(0, $owner->table('sale_items')->where('sale_id', '>=', 1000001)
                ->where(fn ($q) => $q->whereRaw('unit_price % 5 <> 0')->orWhereColumn('unit_price', '<=', 'unit_cost')->orWhereColumn('released', '<>', 'quantity'))->count());

            // Each sale's stored totals (item_count, subtotal, cost) equal its lines.
            $this->assertSame(0, $owner->selectOne('SELECT count(*) AS n FROM sales s
                JOIN (SELECT sale_id, sum(quantity) AS q, sum(quantity * unit_price) AS p, sum(quantity * unit_cost) AS c FROM sale_items GROUP BY sale_id) t
                  ON t.sale_id = s.id
                WHERE s.id >= 1000001 AND (s.item_count <> t.q OR s.subtotal <> t.p OR s.cost <> t.c)')->n);

            // Cash is enough; credit sales belong to the trusted customers and are all paid, so today's balances do not move.
            $this->assertSame(0, $owner->selectOne("SELECT count(*) AS n FROM sales s
                JOIN (SELECT sale_id, sum(quantity * unit_price) AS total FROM sale_items GROUP BY sale_id) t ON t.sale_id = s.id
                WHERE s.id >= 1000001 AND s.payment_type = 'cash' AND s.tendered < t.total - s.discount")->n);
            $this->assertSame(0, $owner->table('sales')->where('id', '>=', 1000001)->where('payment_type', 'credit')
                ->where(fn ($q) => $q->whereNull('customer_id')->orWhere('sold_at', '>=', '2026-07-01'))->count());
            $credit = $owner->selectOne("SELECT coalesce(sum(i.quantity * i.unit_price), 0) AS total FROM sale_items i
                JOIN sales s ON s.id = i.sale_id WHERE s.id >= 1000001 AND s.payment_type = 'credit'")->total;
            $this->assertEquals($credit, $owner->table('customer_payments')->where('id', '>=', 1000001)->sum('amount'));
            $this->assertLessThan(10, $owner->table('customers')->count(), 'no new customers');
            $this->assertSame(10, $owner->table('suppliers')->count(), 'no new suppliers');

            // Stock on hand is untouched; receipts since Dec 1 are in the stock ledger.
            $this->assertSame($stockBefore, $owner->table('products')->orderBy('id')->pluck('stock', 'id')->all());
            $ledgered = $owner->selectOne("SELECT count(*) AS n FROM sale_items i JOIN sales s ON s.id = i.sale_id
                WHERE s.id >= 1000001 AND s.sold_at >= '2026-12-01'")->n;
            $this->assertSame($ledgered, $owner->table('stock_movements')->where('reference', 'like', 'SR-100%')->count());

            // It refuses to run twice, and remove_sales_history() takes it all out again.
            $owner->statement('SAVEPOINT again');
            try {
                $owner->statement('CALL generate_sales_history(p_total => 10)');
                $this->fail('It generated the history twice.');
            } catch (QueryException $e) {
                $this->assertStringContainsString('already there', $e->getMessage());
                $owner->statement('ROLLBACK TO SAVEPOINT again');
            }
            $owner->statement('CALL remove_sales_history()');
            $this->assertSame($salesBefore, $owner->table('sales')->count());
            $this->assertSame(0, $owner->table('customer_payments')->where('id', '>=', 1000001)->count());
        } finally {
            $owner->rollBack();
        }
    }

    public function test_only_the_owner_of_the_tables_may_generate(): void
    {
        $this->assertFalse((bool) DB::selectOne("SELECT has_function_privilege('okaynauto_web',
            'generate_sales_history(integer, date, timestamp, date, date, double precision)', 'EXECUTE') AS ok")->ok);

        DB::beginTransaction();
        try {
            DB::statement('CALL generate_sales_history(p_total => 10)');
            $this->fail('The website generated sales.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('permission denied for procedure generate_sales_history', $e->getMessage());
        } finally {
            DB::rollBack();
        }
    }
}
