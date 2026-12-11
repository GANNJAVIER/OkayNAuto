<?php

namespace Tests\Feature;

use App\Enums\SaleStatus;
use App\Services\Dashboard\DashboardService;
use App\Services\Inventory\ProductService;
use App\Services\Sales\SaleService;
use App\Services\Suppliers\SupplierService;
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

    public function test_deliveries_use_real_supplier_names(): void
    {
        $deliveries = $this->overview()['recent_deliveries'];
        $names = app(SupplierService::class)->supplierOptions();

        $this->assertSame(['DR-0031', 'DR-0030', 'DR-0029'], $deliveries->pluck('reference')->all());
        $deliveries->each(fn ($d) => $this->assertContains($d->supplier, $names));
    }

    public function test_seven_day_chart_comes_from_sales(): void
    {
        $chart = $this->overview()['daily_sales'];
        $december = app(SaleService::class)->list(['from' => '2026-12-01', 'to' => '2026-12-07'])
            ->reject(fn ($s) => $s->status === SaleStatus::Cancelled);

        $this->assertSame(['Dec 1', 'Dec 2', 'Dec 3', 'Dec 4', 'Dec 5', 'Dec 6', 'Dec 7'], $chart['labels']);
        $this->assertEquals(6590.00, end($chart['values']));
        $this->assertEquals($december->sum('total'), array_sum($chart['values']));
    }

    public function test_best_sellers_and_low_stock_use_inventory_products(): void
    {
        $dashboard = $this->overview();
        $products = app(ProductService::class)->list();

        $this->assertSame('Engine Oil 10W-40 (1L)', $dashboard['best_sellers']->first()->product);
        $dashboard['best_sellers']->each(fn ($item) => $this->assertContains($item->product, $products->pluck('name')));

        $this->assertSame(
            $products->where('stock', '<=', DashboardService::LOW_STOCK_THRESHOLD)->sortBy('stock')->pluck('name')->values()->all(),
            $dashboard['low_stock']->pluck('name')->all(),
        );
    }
}
