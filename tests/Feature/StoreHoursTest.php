<?php

namespace Tests\Feature;

use App\Support\StoreHours;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Store hours: Monday to Saturday 7 AM to 3 PM, Sunday 7 AM to 12 NN.
 * The website works at any hour (client), but every sales and purchasing
 * record in the sample data falls inside the hours.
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

    public function test_the_website_can_record_transactions_after_hours(): void
    {
        // Client: the website stays usable when the shop is closed.
        $this->travelTo(Carbon::parse('2026-12-14 16:30'));
        $this->get(route('sales.create'))->assertOk();
        $this->post(route('sales.store'), [])->assertSessionHasErrors('items')->assertSessionMissing('error');

        $this->actingAs($this->user('maricel'));
        $before = DB::table('sales')->count();
        $this->post(route('sales.store'), ['payment_type' => 'cash', 'tendered' => 1000, 'items' => [['product_id' => 1, 'quantity' => 1]]])
            ->assertSessionHasNoErrors();
        $this->assertSame($before + 1, DB::table('sales')->count());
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
