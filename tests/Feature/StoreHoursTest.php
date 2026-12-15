<?php

namespace Tests\Feature;

use App\Support\StoreHours;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Store hours: Monday to Saturday 7 AM to 3 PM, Sunday 7 AM to 12 NN.
 * Transactions are recorded only while the shop is open, and every sales and
 * purchasing record in the sample data falls inside the hours.
 */
class StoreHoursTest extends TestCase
{
    public function test_the_shop_is_open_mon_to_sat_7_to_3_and_sunday_7_to_12(): void
    {
        // Dec 14, 2026 is a Monday; Dec 19 a Saturday; Dec 20 a Sunday.
        foreach ([
            '2026-12-14 06:59' => false, '2026-12-14 07:00' => true, '2026-12-14 14:59' => true, '2026-12-14 15:00' => false,
            '2026-12-19 14:30' => true, '2026-12-19 15:30' => false,
            '2026-12-20 07:00' => true, '2026-12-20 11:59' => true, '2026-12-20 12:00' => false, '2026-12-20 14:00' => false,
        ] as $at => $open) {
            $this->assertSame($open, StoreHours::isOpen(Carbon::parse($at)), $at);
        }

        $this->assertSame('2026-12-20 11:59:00', StoreHours::clamp(Carbon::parse('2026-12-20 14:10'))->toDateTimeString());
        $this->assertSame('2026-12-14 07:00:00', StoreHours::clamp(Carbon::parse('2026-12-14 06:15'))->toDateTimeString());
        $this->assertSame('2026-12-14 10:15:00', StoreHours::clamp(Carbon::parse('2026-12-14 10:15'))->toDateTimeString());
    }

    public function test_transactions_are_refused_while_the_shop_is_closed(): void
    {
        config(['okaynauto.store_hours.enforced' => true]);
        $sales = DB::table('sales')->count();
        $orders = DB::table('purchase_orders')->count();

        foreach (['2026-12-14 16:00', '2026-12-20 12:30', '2026-12-15 06:30'] as $closed) {
            $this->travelTo(Carbon::parse($closed));
            foreach (['sales.store', 'sales.returns.store', 'purchasing.orders.store', 'purchasing.deliveries.store', 'purchasing.returns.store'] as $route) {
                $this->post(route($route), [])->assertRedirect()
                    ->assertSessionHas('error', fn (string $m) => str_starts_with($m, 'The shop is closed'));
            }
        }
        $this->assertSame($sales, DB::table('sales')->count());
        $this->assertSame($orders, DB::table('purchase_orders')->count());

        // The sale page warns before anything is typed.
        $this->get(route('sales.create'))->assertOk()->assertSee('The shop is closed');

        // Open: the request reaches the form checks.
        $this->travelTo(Carbon::parse('2026-12-14 10:00'));
        $this->post(route('sales.store'), [])->assertSessionHasErrors('items')->assertSessionMissing('error');
        $this->get(route('sales.create'))->assertOk()->assertDontSee('The shop is closed');
    }

    public function test_sample_sales_and_purchasing_records_are_within_store_hours(): void
    {
        $closed = fn (string $c) => "($c::time < time '07:00' OR $c::time >= CASE WHEN extract(isodow FROM $c) = 7 THEN time '12:00' ELSE time '15:00' END)";

        foreach (['sales' => 'sold_at', 'sale_returns' => 'returned_at', 'purchase_orders' => 'ordered_at',
            'deliveries' => 'received_at', 'supplier_returns' => 'returned_at', 'customer_payments' => 'recorded_at'] as $table => $column) {
            $this->assertSame([], DB::table($table)->whereRaw($closed($column))->pluck('id')->all(), "$table outside store hours");
        }
        $this->assertSame(0, DB::table('stock_movements')->whereIn('source', ['Sale', 'Sales return', 'Delivery', 'Supplier return'])
            ->whereRaw($closed('at'))->count());
    }
}
