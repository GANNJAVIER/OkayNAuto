<?php

namespace Tests\Feature;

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
        config(['okaynauto.low_stock_level' => 10, 'okaynauto.return_days' => 14]);

        $products = app(ProductService::class)->list();
        $low = $products->filter(fn ($p) => $p->stock <= 10);

        // Dashboard, product badges and Settings all follow the config value.
        $this->assertEqualsCanonicalizing($low->pluck('name')->all(), $this->overview()['low_stock']->pluck('name')->all());
        $low->each(fn ($p) => $this->assertNotSame(StockStatus::InStock, StockStatus::for($p->stock)));

        $settings = app(SettingService::class)->sections();
        $this->assertSame(10, $settings['inventory']->values->low_stock_default);
        $this->assertStringContainsString('within 14 days', $settings['receipts']->values->receipt_footer);
    }

    public function test_dashboard_date_is_the_sample_today(): void
    {
        $this->get('/dashboard')->assertOk()->assertSee('Monday, December 7, 2026');
    }
}
