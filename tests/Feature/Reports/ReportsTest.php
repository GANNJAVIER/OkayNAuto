<?php

namespace Tests\Feature\Reports;

use App\Services\Billing\CustomerService;
use App\Services\Billing\StatementService;
use App\Services\Dashboard\DashboardService;
use App\Services\Inventory\ProductService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Reports\Report;
use App\Services\Reports\ReportService;
use App\Services\Sales\SalesFigures;
use App\Services\Suppliers\SupplierService;
use App\Support\Period;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Reports own no records: every table must match the module that owns the
 * data, and the screen, the CSV and the totals must show the same numbers.
 */
class ReportsTest extends TestCase
{
    private function page(string $category, ?Period $period = null, array $options = []): array
    {
        return app(ReportService::class)->page($category, $period ?? Period::preset('month'), $options);
    }

    public function test_overview_and_every_category_page_render(): void
    {
        $this->withoutVite()->get('/reports')->assertOk()
            ->assertSeeInOrder(['Net sales, this month', '₱64,350.00', 'Gross profit, this month', '₱12,585.00',
                'Sales &amp; Profit', 'Inventory', 'Purchasing', 'Suppliers', 'Receivables', 'Billing'], false);

        foreach (ReportService::CATEGORIES as $key => $category) {
            $html = $this->withoutVite()->get("/reports/{$key}")->assertOk()
                ->assertSee($category['title'].' report')
                ->assertSee('Print / PDF')
                ->assertSee('Export CSV');

            foreach ($this->page($key)['reports'] as $report) {
                $html->assertSee($report->title);
            }
        }

        $this->get('/reports/profit')->assertNotFound();
        $this->get('/reports/sales/export?report=nothing')->assertNotFound();
    }

    public function test_sidebar_lists_each_report_and_marks_the_open_one(): void
    {
        $this->withoutVite()->get('/reports/suppliers')->assertOk()
            ->assertSee('href="'.route('reports.show', 'suppliers').'" class="active"', false)
            ->assertSee('href="'.route('reports.show', 'sales').'" class=""', false)
            ->assertSee('href="'.route('reports.index').'" class=""', false);
    }

    public function test_sales_report_matches_sales_figures(): void
    {
        $figures = app(SalesFigures::class);
        $total = $figures->between('2026-12-01', '2026-12-07');
        $reports = $this->page('sales')['reports'];

        $this->assertEquals($total, array_intersect_key($reports['summary']->totals, $total));
        $this->assertEquals($total['net'], round($reports['summary']->rows->sum('net'), 2));
        $this->assertCount(7, $reports['summary']->rows);
        $this->assertEquals($total['gross'], $reports['products']->totals['sales']);
        $this->assertEquals(round($total['gross'] - $total['discounts'], 2), $reports['payment-types']->totals['amount']);
        $this->assertEquals($total['refunds'], $reports['refunds']->totals['refund_total']);

        // The dashboard shows the same net sales for the same dates.
        $this->assertEquals($total['net'], app(DashboardService::class)->overview(Period::preset('month'))['stats']['net_sales']);
    }

    public function test_sales_grouping(): void
    {
        $long = $this->page('sales', $this->custom('2026-08-01', '2026-12-07'));
        $this->assertSame('week', ReportService::defaultGroup($this->custom('2026-10-01', '2026-12-07')));
        $this->assertSame('month', $long['options']['by']);
        $this->assertSame(['August 2026', 'September 2026', 'October 2026', 'November 2026', 'December 2026'],
            $long['reports']['summary']->rows->pluck('label')->all());

        $weeks = $this->page('sales', options: ['by' => 'week']);
        $this->assertSame(['Dec 1 – Dec 6', 'Dec 7'], $weeks['reports']['summary']->rows->pluck('label')->all());
        $this->assertSame('day', $this->page('sales', options: ['by' => 'year'])['options']['by']);

        $this->withoutVite()->get('/reports/sales?period=month&by=week')->assertOk()
            ->assertSee('Sales and profit by week')
            ->assertSee('aria-current="true" >By week', false);
    }

    public function test_days_without_sales_are_left_out_of_the_day_table_only(): void
    {
        $page = $this->page('sales', $this->custom('2026-11-01', '2026-11-30'), ['by' => 'day']);
        $summary = $page['reports']['summary'];
        $total = app(SalesFigures::class)->between('2026-11-01', '2026-11-30');

        $this->assertCount(30, $page['chart']['labels'], 'the chart keeps every day');
        $this->assertLessThan(30, $summary->rows->count());
        $summary->rows->each(fn ($row) => $this->assertTrue($row['sales'] > 0 || $row['refunds'] > 0));
        $this->assertEquals($total['net'], round($summary->rows->sum('net'), 2));
        $this->assertEquals($total['net'], $summary->totals['net']);
        $this->assertStringContainsString((30 - $summary->rows->count()).' days with no sales are not listed.', $summary->note);

        // Weeks and months keep every row, and a week with every day sold has no note.
        // Nov 1, 2026 is a Sunday and Nov 30 a Monday: six weeks, cut to the month.
        $this->assertCount(6, $this->page('sales', $this->custom('2026-11-01', '2026-11-30'), ['by' => 'week'])['reports']['summary']->rows);
        $this->assertStringNotContainsString('not listed', $this->page('sales')['reports']['summary']->note);
    }

    public function test_inventory_purchasing_and_supplier_reports_match_their_modules(): void
    {
        $products = app(ProductService::class)->list();
        $inventory = $this->page('inventory')['reports'];
        $this->assertCount($products->count(), $inventory['stock']->rows);
        $this->assertEquals(round($products->sum(fn ($p) => $p->cost * $p->stock), 2), $inventory['stock']->totals['value']);
        $this->assertSame(['Wiper Blade 22"', 'Brake Pads (Front)'], $inventory['low-stock']->rows->pluck('name')->all());
        $this->assertEquals(-140.00, $inventory['count-variances']->totals['variance_value']);

        $deliveries = app(PurchaseService::class)->deliveries(['from' => '2026-12-01', 'to' => '2026-12-07']);
        $purchasing = $this->page('purchasing')['reports'];
        $this->assertEquals($deliveries->sum('invoice_total'), $purchasing['deliveries']->totals['invoice_total']);
        $this->assertEquals($purchasing['deliveries']->totals['invoice_total'], $purchasing['by-supplier']->totals['received']);
        $this->assertEquals($purchasing['orders']->totals['ordered_value'], $purchasing['by-supplier']->totals['ordered_value']);

        $suppliers = $this->page('suppliers')['reports'];
        $open = app(SupplierService::class)->payables(['status' => 'open']);
        $this->assertEquals(round($open->sum('balance'), 2), $suppliers['payables']->totals['balance']);
        $this->assertEquals($suppliers['payables']->totals['balance'], $suppliers['suppliers']->totals['balance']);
        $this->assertSame($open->sortBy('due_date')->pluck('invoice')->values()->all(), $suppliers['payables']->rows->pluck('invoice')->all());
    }

    public function test_receivables_and_billing_reports_match_billing(): void
    {
        $receivables = $this->page('receivables')['reports'];
        $aging = app(CustomerService::class)->aging();

        $this->assertEquals(array_sum($aging['values']), $receivables['aging']->totals['total']);
        $this->assertEquals($receivables['aging']->totals['total'], $receivables['balances']->totals['balance']);
        $this->assertEquals(round($receivables['aging']->rows->sum('total'), 2), $receivables['aging']->totals['total']);
        $this->assertEquals(app(DashboardService::class)->overview()['stats']['receivables'], $receivables['balances']->totals['balance']);
        $this->assertEquals($receivables['payments']->totals['amount'], $receivables['collections']->totals['amount']);

        $statements = app(StatementService::class);
        $october = $statements->list($statements->period('final', '2026-10', null));
        $billing = $this->page('billing', options: ['month' => '2026-10']);
        $this->assertSame('2026-10', $billing['options']['month']);
        $this->assertEquals(round($october->sum('ending_balance'), 2), $billing['reports']['statements']->totals['ending_balance']);
        $this->assertSame('2026-11', $this->page('billing', options: ['month' => '1999-01'])['options']['month']);

        $this->withoutVite()->get('/reports/billing?month=2026-10')->assertOk()
            ->assertSee('<option value="2026-10" selected>', false)
            ->assertSee(route('billing.statements.show', [1, 'type' => 'final', 'month' => '2026-10']));
    }

    public function test_csv_export_is_the_table_on_screen(): void
    {
        $response = $this->get('/reports/sales/export?report=summary&period=custom&from=2026-12-01&to=2026-12-07');
        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload('sales-summary-2026-12-01-to-2026-12-07.csv');

        $csv = $response->streamedContent();
        $report = $this->page('sales', $this->custom('2026-12-01', '2026-12-07'))['reports']['summary'];
        $lines = explode("\r\n", trim($csv));

        $this->assertSame("\u{FEFF}Day,Sales,Gross sales,Discounts,Refunds,Net sales,Cost,Gross profit,Margin", $lines[0]);
        $this->assertCount($report->rows->count() + 2, $lines);
        $this->assertSame('Total,32,65235,5,880,64350,51765,12585,19.6', end($lines));
        $this->assertStringContainsString('"Sun, Dec 6",5,10415,0,360,10055,', $csv);

        // Enum labels, not codes; links are not exported.
        $stock = $this->get('/reports/inventory/export?report=stock')->assertDownload('inventory-stock-2026-12-01-to-2026-12-07.csv')->streamedContent();
        $this->assertStringContainsString(',Low stock', $stock);
        $this->assertStringNotContainsString('http', $stock);

        $this->get('/reports/suppliers/export?report=payables')->assertDownload('suppliers-payables-as-of-2026-12-07.csv');
        $this->get('/reports/billing/export?report=statements&month=2026-10')->assertDownload('billing-statements-2026-10.csv');
    }

    public function test_page_links_keep_the_dates(): void
    {
        $this->withoutVite()->get('/reports/purchasing?period=custom&from=2026-11-01&to=2026-11-30')->assertOk()
            ->assertSee('Custom dates')
            ->assertSee('Nov 1 – Nov 30, 2026')
            ->assertSee(route('reports.export', ['purchasing', 'report' => 'orders', 'period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30']))
            ->assertSee(route('reports.show', ['sales', 'period' => 'custom', 'from' => '2026-11-01', 'to' => '2026-11-30']));

        // A bad date falls back to this month, the reports' default.
        $this->withoutVite()->get('/reports/sales?period=custom&from=2026-13-01&to=x')->assertOk()->assertSee('This month');
    }

    public function test_report_values_show_and_export_alike(): void
    {
        $report = new Report('t', 'Test', [
            'name' => Report::column('Name'),
            'qty' => Report::column('Qty', 'int'),
            'amount' => Report::column('Amount', 'money'),
            'rate' => Report::column('Rate', 'percent'),
        ], collect([['name' => 'Oil', 'qty' => 1200, 'amount' => 1234.5, 'rate' => 19.55, '_link' => '/x']]), ['qty' => 1200, 'amount' => 1234.5]);

        $this->assertSame('1,200', $report->display('qty', 1200));
        $this->assertSame('₱1,234.50', $report->display('amount', 1234.5));
        $this->assertSame('19.6%', $report->display('rate', 19.55));
        $this->assertSame('—', $report->display('name', null));
        $this->assertSame([['Oil', 1200, 1234.5, 19.55], ['Total', 1200, 1234.5, null]], $report->csvRows()->all());
    }

    private function custom(string $from, string $to): Period
    {
        return Period::fromRequest(Request::create('/', 'GET', ['period' => 'custom', 'from' => $from, 'to' => $to]));
    }
}
