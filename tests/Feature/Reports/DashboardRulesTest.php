<?php

namespace Tests\Feature\Reports;

use App\Enums\SaleStatus;
use App\Enums\StockStatus;
use App\Services\Admin\SettingService;
use App\Services\Dashboard\DashboardService;
use App\Services\Inventory\ProductService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Reports\ReportService;
use App\Services\Sales\ReturnService;
use App\Services\Sales\SaleService;
use App\Services\Suppliers\SupplierService;
use App\Support\Period;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The dashboard owns no records: every figure must match the module that owns it.
 */
class DashboardRulesTest extends TestCase
{
    private function overview(): array
    {
        return app(DashboardService::class)->overview();
    }

    public function test_payables_come_from_suppliers(): void
    {
        $dashboard = $this->overview();
        $suppliers = app(SupplierService::class);

        $this->assertEquals($suppliers->payableSummary()['outstanding'], $dashboard['stats']['payables_due']);
        $this->assertSame(
            $suppliers->payables(['status' => 'open'])->take(3)->pluck('invoice')->all(),
            $dashboard['payables_due']->pluck('invoice')->all(),
        );
        $this->assertSame(['INV-D-0552', 'INV-B-8701', 'INV-B-8790'], $dashboard['payables_due']->pluck('invoice')->all());
    }

    public function test_deliveries_come_from_purchasing(): void
    {
        $deliveries = $this->overview()['recent_deliveries'];
        $names = app(SupplierService::class)->supplierOptions();

        $this->assertSame(['DR-0031', 'DR-0030', 'DR-0029'], $deliveries->pluck('number')->all());
        $this->assertSame(
            app(PurchaseService::class)->deliveries()->take(3)->pluck('id')->all(),
            $deliveries->pluck('id')->all(),
        );
        $deliveries->each(fn ($d) => $this->assertContains($d->supplier, $names));
    }

    public function test_seven_day_chart_is_net_sales_from_sales_and_returns(): void
    {
        $chart = $this->overview()['daily_sales'];
        $december = app(SaleService::class)->list(['from' => '2026-12-01', 'to' => '2026-12-07'])
            ->reject(fn ($s) => $s->status === SaleStatus::Cancelled);
        $refunds = app(ReturnService::class)->list(['from' => '2026-12-01', 'to' => '2026-12-07'])->sum('refund_total');

        $this->assertSame(['Dec 1', 'Dec 2', 'Dec 3', 'Dec 4', 'Dec 5', 'Dec 6', 'Dec 7'], $chart['labels']);
        $this->assertEquals(6590.00, end($chart['values']));
        $this->assertGreaterThan(0, $refunds);
        $this->assertEquals(round($december->sum('total') - $refunds, 2), round(array_sum($chart['values']), 2));
    }

    public function test_best_sellers_and_low_stock_use_inventory_products(): void
    {
        $dashboard = $this->overview();
        $products = app(ProductService::class)->list();

        // Best sellers follow the period picker (default today) and are the top of the
        // Sales & Profit report's "Products sold" for the same dates.
        $month = app(DashboardService::class)->overview(Period::preset('month'))['best_sellers'];
        $report = app(ReportService::class)->page('sales', Period::preset('month'))['reports']['products']->rows;
        $this->assertSame('Engine Oil 10W-40 (1L)', $month->first()->product);
        $this->assertSame($report->take(5)->pluck('product')->all(), $month->pluck('product')->all());
        $this->assertSame($report->take(5)->pluck('sales')->all(), $month->pluck('sales')->all());
        $this->assertSame('Air Filter', $dashboard['best_sellers']->first()->product);
        $month->merge($dashboard['best_sellers'])->each(fn ($item) => $this->assertContains($item->product, $products->pluck('name')));

        $this->assertSame(
            $products->where('stock', '<=', config('okaynauto.low_stock_level'))->sortBy('stock')->pluck('name')->values()->all(),
            $dashboard['low_stock']->pluck('name')->all(),
        );
    }

    public function test_low_stock_level_and_return_period_have_one_source(): void
    {
        // The owner saves the default for new products in Settings; every request then uses it (ApplySettings).
        app(SettingService::class)->save('inventory', ['low_stock_default' => 10]);
        config(['okaynauto.return_days' => 14]);
        $this->get('/dashboard')->assertOk();
        $this->assertSame(10, config('okaynauto.low_stock_level'));
        $this->get('/inventory/products/create')->assertOk()->assertSee('name="low_stock_level"', false)->assertSee('value="10"', false);

        // FR-INV-10: each product is judged by its own level. Product 1 sits exactly
        // at its level (low); every other product's level is 0 (low only when out).
        $stock = (int) DB::table('products')->where('id', 1)->value('stock');
        $this->asFixtures(function () use ($stock) {
            DB::table('products')->update(['low_stock_level' => 0]);
            DB::table('products')->where('id', 1)->update(['low_stock_level' => $stock]);
        });
        $this->app->forgetScopedInstances();

        $products = app(ProductService::class)->list();
        $low = $products->filter(fn ($p) => $p->id === 1 || $p->stock <= 0);
        $this->assertContains(1, $low->pluck('id')->all());

        // Dashboard, product badges and the reorder shortcut all follow it.
        $this->assertEqualsCanonicalizing($low->pluck('name')->all(), $this->overview()['low_stock']->pluck('name')->all());
        $products->each(fn ($p) => $this->assertSame($low->contains('id', $p->id), $p->status !== StockStatus::InStock, $p->name));
        $this->assertSame(StockStatus::Low, StockStatus::for(5, 5));
        $this->assertSame(StockStatus::InStock, StockStatus::for(6, 5));
        $this->assertSame(StockStatus::Out, StockStatus::for(0, 5));

        $settings = app(SettingService::class)->sections();
        $this->assertSame(10, $settings['inventory']->values->low_stock_default);
        // The receipt message starts from the return period; once saved, it is the owner's own words.
        $this->assertStringContainsString('within 14 days', SettingService::defaults()['receipts']['receipt_footer']);
    }

    public function test_dashboard_date_is_the_sample_today(): void
    {
        $this->get('/dashboard')->assertOk()->assertSee('Monday, December 7, 2026');
    }

    public function test_speedometer_compares_the_last_day_with_the_best_day(): void
    {
        $dashboard = $this->overview();
        $daily = $dashboard['daily_sales'];
        $pace = $dashboard['pace'];

        $this->assertSame(end($daily['labels']), $pace['day']);
        $this->assertEquals(end($daily['values']), $pace['value']);
        $this->assertEquals(max($daily['values']), $pace['best']);
        $this->assertSame((int) round($pace['value'] / $pace['best'] * 100), $pace['percent']);

        // No sales at all: the gauge rests at 0, never divides by zero.
        $this->assertSame(0, app(DashboardService::class)->pace(['labels' => ['Dec 1', 'Dec 2'], 'values' => [0, 0]])['percent']);

        $this->withoutVite()->get('/dashboard')->assertOk()
            ->assertSee('aria-label="'.$pace['day'].' sales are '.$pace['percent'].'% of the best day in the chart, '.$pace['best_day'].'"', false)
            ->assertSee(route('sales.create'), false);
    }
}
