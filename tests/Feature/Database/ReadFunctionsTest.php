<?php

namespace Tests\Feature\Database;

use App\Enums\SaleStatus;
use App\Models\User;
use App\Services\Sales\SaleService;
use App\Services\Sales\SalesFigures;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The stored functions that search and total the sales (migration
 * create_read_functions) and the sale totals kept by the trigger
 * sale_items_totals (migration add_sale_totals). They must give the same
 * answers as adding up the lines one by one.
 */
class ReadFunctionsTest extends TestCase
{
    public function test_each_sale_keeps_the_totals_of_its_lines(): void
    {
        $this->assertSame(0, $this->salesWithWrongTotals());

        // A line added, changed and removed directly: the sale's totals follow.
        $sale = DB::table('sales')->where('cancel_approved', true)->value('id'); // even a cancelled sale
        $before = DB::table('sales')->find($sale);
        $product = DB::table('products')->whereNotIn('id', DB::table('sale_items')->where('sale_id', $sale)->select('product_id'))->value('id');
        $this->asFixtures(fn () => DB::table('sale_items')->insert(['sale_id' => $sale, 'product_id' => $product, 'quantity' => 2, 'unit_price' => 100, 'unit_cost' => 60, 'released' => 2]));
        $this->asFixtures(fn () => DB::table('sale_items')->where('sale_id', $sale)->where('product_id', $product)->update(['quantity' => 3]));
        $after = DB::table('sales')->find($sale);
        $this->assertSame($before->item_count + 3, $after->item_count);
        $this->assertEquals($before->subtotal + 300, $after->subtotal);
        $this->assertEquals($before->cost + 180, $after->cost);

        $this->asFixtures(fn () => DB::table('sale_items')->where('sale_id', $sale)->where('product_id', $product)->delete());
        $this->assertEquals($before->subtotal, DB::table('sales')->where('id', $sale)->value('subtotal'));
        $this->assertSame(0, $this->salesWithWrongTotals());
    }

    public function test_the_history_search_finds_the_same_sales_as_the_screen_shows(): void
    {
        $sales = app(SaleService::class);
        $everything = $sales->list();
        $this->assertSame(DB::table('sales')->count(), $everything->count());
        $this->assertSame($everything->sortByDesc('date')->pluck('id')->values()->all(), $everything->pluck('id')->all(), 'newest first');

        foreach ([
            ['status' => SaleStatus::Cancelled->value], ['status' => SaleStatus::CancelRequested->value],
            ['status' => SaleStatus::PartiallyReleased->value], ['status' => SaleStatus::Completed->value],
            ['type' => 'credit'], ['from' => '2026-12-07', 'to' => '2026-12-07'],
        ] as $filter) {
            $expected = $everything->filter(fn ($s) => match (array_key_first($filter)) {
                'status' => $s->status->value === $filter['status'],
                'type' => $s->payment_type->value === $filter['type'],
                'from' => str_starts_with($s->date, '2026-12-07'),
            })->pluck('id')->values()->all();
            $this->assertNotEmpty($expected, json_encode($filter));
            $this->assertSame($expected, $sales->list($filter)->pluck('id')->all(), json_encode($filter));
        }

        // By receipt number, customer or product name.
        $sale = $everything->firstWhere('customer_id', '!==', null);
        $this->assertContains($sale->id, $sales->list(['q' => $sale->number])->pluck('id'));
        $this->assertContains($sale->id, $sales->list(['q' => (string) $sale->id])->pluck('id'));
        $this->assertContains($sale->id, $sales->list(['q' => mb_strtoupper($sale->customer)])->pluck('id'));
        $this->assertContains($sale->id, $sales->list(['q' => $sale->items->first()->name])->pluck('id'));
        $this->assertSame([], $sales->list(['q' => 'nothing like this'])->all());
    }

    public function test_the_totals_row_counts_every_page(): void
    {
        $this->actingAs(User::where('role', 'owner')->first());
        $counted = app(SaleService::class)->list()->where('status', '!==', SaleStatus::Cancelled);

        $this->get(route('sales.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Total ('.$counted->count().' sales, cancelled not counted, all pages)')
            ->assertSee('₱'.number_format($counted->sum('total'), 2));
    }

    public function test_the_figures_match_the_sales_one_by_one(): void
    {
        $from = '2026-11-01';
        $to = '2026-12-07';
        $sales = app(SaleService::class)->list(['from' => $from, 'to' => $to])->where('status', '!==', SaleStatus::Cancelled);
        $figures = app(SalesFigures::class);

        $total = $figures->between($from, $to);
        $this->assertSame($sales->count(), $total['sales']);
        $this->assertEquals(round($sales->sum('subtotal'), 2), $total['gross']);
        $this->assertEquals(round($sales->sum('discount'), 2), $total['discounts']);

        foreach (['day', 'week', 'month'] as $by) {
            $parts = $figures->breakdown($from, $to, $by);
            $this->assertSame($total['sales'], $parts->sum('sales'), $by);
            $this->assertEquals($total['net'], round($parts->sum('net'), 2), $by);
            $this->assertEquals($total['cost'], round($parts->sum('cost'), 2), $by);
        }

        $byProduct = $figures->byProduct($from, $to);
        $this->assertSame($sales->sum('item_count'), $byProduct->sum('quantity'));
        $this->assertEquals(round($sales->sum('subtotal'), 2), round($byProduct->sum('sales'), 2));

        $byType = $figures->byPaymentType($from, $to)->keyBy(fn ($row) => $row->type->value);
        $this->assertSame($sales->where('payment_type.value', 'cash')->count(), $byType['cash']->sales);
        $this->assertEquals(round($sales->sum('total'), 2), round($byType->sum('amount'), 2));
    }

    public function test_only_the_website_roles_may_run_them(): void
    {
        foreach (['search_sales(text, text, text, date, date, integer, integer)', 'sales_figures(date, date, text)', 'credit_receipts(date)'] as $function) {
            $this->assertTrue((bool) DB::selectOne("SELECT has_function_privilege('okn_cashier', ?, 'EXECUTE') AS ok", [$function])->ok, $function);
            $this->assertFalse((bool) DB::selectOne("SELECT has_function_privilege('public', ?, 'EXECUTE') AS ok", [$function])->ok, $function);
        }
    }

    private function salesWithWrongTotals(): int
    {
        return DB::selectOne('SELECT count(*) AS n FROM sales s
            LEFT JOIN (SELECT sale_id, sum(quantity) AS q, sum(quantity * unit_price) AS p, sum(quantity * unit_cost) AS c FROM sale_items GROUP BY sale_id) t
              ON t.sale_id = s.id
            WHERE s.item_count <> coalesce(t.q, 0) OR s.subtotal <> coalesce(t.p, 0) OR s.cost <> coalesce(t.c, 0)')->n;
    }
}
