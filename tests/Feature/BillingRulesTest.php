<?php

namespace Tests\Feature;

use App\Services\Billing\CustomerService;
use App\Services\Billing\Ledger;
use App\Services\Billing\StatementService;
use App\Services\Dashboard\DashboardService;
use App\Support\SampleData;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Billing rules: terms, oldest-first payments, advances, aging and credit hold.
 */
class BillingRulesTest extends TestCase
{
    private function receipts(array $balances): Collection
    {
        return SampleData::collect(array_map(fn ($id, $balance) => ['id' => $id, 'balance' => $balance], array_keys($balances), $balances));
    }

    public function test_payment_pays_oldest_receipts_first(): void
    {
        $split = Ledger::allocate($this->receipts([1 => 1000.00, 2 => 500.00, 3 => 800.00]), 1200.00);

        $this->assertSame([['receipt_id' => 1, 'amount' => 1000.00], ['receipt_id' => 2, 'amount' => 200.00]], $split['allocations']);
        $this->assertSame(0.0, $split['advance']);
    }

    public function test_payment_beyond_the_balance_is_an_advance(): void
    {
        $split = Ledger::allocate($this->receipts([1 => 300.00]), 1000.00);

        $this->assertSame([['receipt_id' => 1, 'amount' => 300.00]], $split['allocations']);
        $this->assertSame(700.00, $split['advance']);

        $this->assertSame(500.00, Ledger::allocate($this->receipts([]), 500.00)['advance']);
    }

    public function test_receipts_are_due_a_week_after_their_month_ends(): void
    {
        $this->assertSame(7, config('okaynauto.billing_due_days'));
        $this->assertSame('2026-12-07', Ledger::dueDate('2026-11-01'));
        $this->assertSame('2026-12-07', Ledger::dueDate('2026-11-30'));
        $this->assertSame('2026-03-07', Ledger::dueDate('2026-02-28'));

        $receipts = app(Ledger::class)->receipts()->keyBy('reference');

        // November sales are due Dec 7 (today in the sample data): not overdue yet.
        $this->assertSame('2026-12-07', $receipts['SR-0121']->due_date);
        $this->assertSame(0, $receipts['SR-0121']->days_overdue);
        // October sales were due Nov 7, whatever day of October they were made.
        $this->assertSame('2026-11-07', $receipts['SR-0098']->due_date);
        $this->assertSame(30, $receipts['SR-0098']->days_overdue);
        $this->assertSame(30, $receipts['SR-0118']->days_overdue);
    }

    public function test_unpaid_months_roll_into_the_next_statement(): void
    {
        $service = app(StatementService::class);
        $november = $service->period('final', '2026-11', null);

        // ABC paid October before November closed: November only.
        $abc = $service->forCustomer(1, $november);
        $this->assertSame('November 2026', $abc->covers);
        $this->assertSame('2026-11-01', $abc->start);

        // Rizal still owes September and October: one SOA for all three months.
        $rizal = $service->forCustomer(2, $november);
        $this->assertSame('September – November 2026', $rizal->covers);
        $this->assertSame('2026-09-01', $rizal->start);
        $this->assertEquals(2400.00, $rizal->previous_balance);
        $this->assertEquals(22350.00, $rizal->charges);
        $this->assertEquals(2400.00, $rizal->payments);
        $this->assertEquals(22350.00, $rizal->ending_balance);
        $this->assertSame(['SR-0071', 'OR-0030', 'SR-0098', 'SR-0118'], $rizal->lines->pluck('reference')->all());
        $this->assertSame('2026-12-07', $rizal->due_date);
    }

    public function test_aging_buckets(): void
    {
        $this->assertSame(0, CustomerService::bucket(0));
        $this->assertSame(1, CustomerService::bucket(30));
        $this->assertSame(2, CustomerService::bucket(31));
        $this->assertSame(2, CustomerService::bucket(60));
        $this->assertSame(3, CustomerService::bucket(61));
    }

    public function test_overdue_customer_is_on_credit_hold(): void
    {
        $customers = app(CustomerService::class)->list()->keyBy('name');

        $this->assertTrue($customers['Rizal Trucking']->credit_hold);
        $this->assertFalse($customers['ABC Company']->credit_hold);
    }

    public function test_dashboard_receivables_come_from_billing(): void
    {
        $dashboard = app(DashboardService::class)->overview();

        $this->assertEquals(45990.00, $dashboard['stats']['receivables']);
        $this->assertEquals(22350.00, $dashboard['stats']['overdue_receivables']);
        $this->assertEquals([23640, 20700, 0, 1650], $dashboard['aging']['values']);
    }
}
