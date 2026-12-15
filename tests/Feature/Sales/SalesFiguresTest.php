<?php

namespace Tests\Feature\Sales;

use App\Enums\SaleStatus;
use App\Services\Dashboard\DashboardService;
use App\Services\Inventory\ProductService;
use App\Services\Sales\ReturnService;
use App\Services\Sales\SaleService;
use App\Services\Sales\SalesFigures;
use App\Support\Period;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * One calculation of the sales figures (SalesFigures), and the period picker
 * (Period) that chooses its dates. The numbers must agree on every screen.
 */
class SalesFiguresTest extends TestCase
{
    private function figures(string $from, string $to): array
    {
        return app(SalesFigures::class)->between($from, $to);
    }

    public function test_figures_add_up_from_sales_and_returns(): void
    {
        $sales = app(SaleService::class)->list(['from' => '2026-12-01', 'to' => '2026-12-07'])
            ->reject(fn ($s) => $s->status === SaleStatus::Cancelled);
        $returns = app(ReturnService::class)->list(['from' => '2026-12-01', 'to' => '2026-12-07']);
        $f = $this->figures('2026-12-01', '2026-12-07');

        $this->assertSame($sales->count(), $f['sales']);
        $this->assertEquals($sales->sum('subtotal'), $f['gross']);
        $this->assertEquals($sales->sum('discount'), $f['discounts']);
        $this->assertEquals($returns->sum('refund_total'), $f['refunds']);
        $this->assertEquals(880.00, $f['refunds']);
        $this->assertEquals(round($f['gross'] - $f['discounts'] - $f['refunds'], 2), $f['net']);
        $this->assertEquals(round($f['net'] - $f['cost'], 2), $f['profit']);
        $this->assertEquals(64350.00, $f['net']);
    }

    public function test_cancelled_sales_do_not_count(): void
    {
        $cancelled = app(SaleService::class)->find(152);
        $this->assertSame(SaleStatus::Cancelled, $cancelled->status);

        $day = substr($cancelled->date, 0, 10);
        $counted = app(SaleService::class)->list(['from' => $day, 'to' => $day])
            ->reject(fn ($s) => $s->status === SaleStatus::Cancelled);

        $this->assertEquals($counted->sum('subtotal'), $this->figures($day, $day)['gross']);
        $this->assertSame($counted->count(), $this->figures($day, $day)['sales']);
    }

    public function test_sale_costs_are_stored_on_the_line_not_todays_cost(): void
    {
        $sales = app(SaleService::class);
        $today = app(ProductService::class)->find(1)->cost;

        $before = $sales->findByNumber('SR-0153')->items->firstWhere('product_id', 1);
        $after = $sales->findByNumber('SR-0166')->items->firstWhere('product_id', 1);

        // Oil cost went up on Dec 6 (delivery DR-0031): the Dec 5 sale keeps the old cost.
        $this->assertEquals(228.00, $before->unit_cost);
        $this->assertEquals(240.00, $after->unit_cost);
        $this->assertEquals($today, $after->unit_cost);
        $this->assertNotEquals($today, $before->unit_cost);
    }

    public function test_returns_change_cost_by_what_came_back_and_went_out(): void
    {
        $sales = app(SaleService::class);
        $saleCost = fn (string $day) => $sales->list(['from' => $day, 'to' => $day])
            ->reject(fn ($s) => $s->status === SaleStatus::Cancelled)->sum('cost');

        // RT-0011, Dec 2: damaged spark plug refunded. It is lost, so its cost stays.
        $this->assertEquals($saleCost('2026-12-02'), $this->figures('2026-12-02', '2026-12-02')['cost']);
        // RT-0012, Dec 6: sellable air filter refunded and put back in stock.
        $this->assertEquals($saleCost('2026-12-06') - 276.00, $this->figures('2026-12-06', '2026-12-06')['cost']);
        // RT-0013, Dec 7: leaking oil exchanged. The replacement bottle went out.
        $this->assertEquals($saleCost('2026-12-07') + 240.00, $this->figures('2026-12-07', '2026-12-07')['cost']);
    }

    public function test_daily_values_add_up_to_the_period(): void
    {
        $figures = app(SalesFigures::class);
        $daily = $figures->daily('2026-12-01', '2026-12-07');

        $this->assertCount(7, $daily['values']);
        $this->assertEquals($figures->between('2026-12-01', '2026-12-07')['net'], round(array_sum($daily['values']), 2));

        $long = $figures->daily('2026-08-01', '2026-12-07');
        $this->assertSame(['Aug 2026', 'Sep 2026', 'Oct 2026', 'Nov 2026', 'Dec 2026'], $long['labels']);
        $this->assertEquals($figures->between('2026-08-01', '2026-12-07')['net'], round(array_sum($long['values']), 2));
    }

    public function test_dashboard_uses_the_figures_for_the_picked_period(): void
    {
        $month = $this->figures('2026-12-01', '2026-12-07');
        $dashboard = app(DashboardService::class)->overview(Period::preset('month'));

        $this->assertEquals($month['net'], $dashboard['stats']['net_sales']);
        $this->assertSame($month['sales'], $dashboard['stats']['sales_count']);

        $this->withoutVite()->get('/dashboard?period=month')->assertOk()
            ->assertSeeInOrder(['This month', 'Dec 1 – Dec 7, 2026', 'Net sales, this month', '₱64,350.00', '32 sales'])
            ->assertSee('aria-current="true" >This month', false);
    }

    public function test_period_presets(): void
    {
        $this->assertSame(['2026-12-07', '2026-12-07'], $this->range(Period::preset('today')));
        $this->assertSame(['2026-12-07', '2026-12-07'], $this->range(Period::preset('week'))); // Dec 7, 2026 is a Monday
        $this->assertSame(['2026-12-01', '2026-12-07'], $this->range(Period::preset('month')));
        $this->assertSame(['2026-12-01', '2026-12-07'], Period::preset('today')->chartRange(7));
        $this->assertSame('Dec 1 – Dec 7, 2026', Period::preset('month')->dates());
    }

    public function test_custom_period_is_checked_not_trusted(): void
    {
        $period = fn (array $query) => $this->range(Period::fromRequest(Request::create('/dashboard', 'GET', $query)));

        $this->assertSame(['2026-11-01', '2026-11-30'], $period(['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30']));
        $this->assertSame(['2026-11-01', '2026-11-30'], $period(['period' => 'custom', 'from' => '2026-11-30', 'to' => '2026-11-01']));
        // At most 366 days, counted back from "to".
        $this->assertSame(['2024-12-31', '2025-12-31'], $period(['period' => 'custom', 'from' => '2020-01-01', 'to' => '2025-12-31']));
        $this->assertSame('Custom dates', Period::fromRequest(Request::create('/', 'GET', ['period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30']))->name());

        foreach ([
            ['period' => 'custom', 'from' => '2026-02-30', 'to' => '2026-03-01'],
            ['period' => 'custom', 'from' => 'yesterday', 'to' => '2026-03-01'],
            ['period' => 'custom', 'from' => ['2026-01-01'], 'to' => '2026-03-01'],
            ['period' => 'custom'],
            ['period' => 'year'],
            ['period' => ['month']],
        ] as $query) {
            $this->assertSame(['2026-12-07', '2026-12-07'], $period($query), json_encode($query));
        }

        $this->withoutVite()->get('/dashboard?period=custom&from=2026-02-30&to=x')->assertOk()->assertSee('Net sales, today');
    }

    public function test_period_picker_keeps_other_filters(): void
    {
        $html = $this->blade('<x-period-picker :period="$period" />', [
            'period' => Period::preset('week'),
        ]);

        $html->assertSee('aria-label="Period"', false)
            ->assertSee('aria-label="From date"', false)
            ->assertSee('aria-label="To date"', false)
            ->assertSee('name="period" value="custom"', false);

        $this->withoutVite()->get('/dashboard?period=week&branch=main')->assertOk()
            ->assertSee('name="branch" value="main"', false)
            ->assertSee('period=month&amp;branch=main', false);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function range(Period $period): array
    {
        return [$period->from, $period->to];
    }
}
