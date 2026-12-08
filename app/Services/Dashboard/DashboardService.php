<?php

namespace App\Services\Dashboard;

use App\Enums\BalanceStatus;
use App\Enums\PaymentType;
use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Data for the dashboard overview.
 *
 * Frontend-first: every method returns sample data. In the backend phase,
 * replace each method body with a query (or a call to the owning module's
 * service) and keep the method names and returned shapes, so the dashboard
 * view does not change.
 */
class DashboardService
{
    /**
     * Placeholder low-stock threshold. The client has no minimum stock levels
     * yet; configurable thresholds are pending approval.
     */
    public const LOW_STOCK_THRESHOLD = 5;

    /**
     * Everything the dashboard view needs, keyed by view variable name.
     *
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $receivables = $this->customerBalances();
        $payables = $this->payablesDue();
        $todaySales = $this->recentSales()->where('date', '>=', '2026-12-07');

        return [
            'stats' => [
                'sales_today' => $todaySales->sum('total'),
                'transactions_today' => $todaySales->count(),
                'receivables' => $receivables->sum('balance'),
                'overdue_receivables' => $receivables->where('status', BalanceStatus::Overdue)->sum('balance'),
                'payables_due' => $payables->sum(fn ($p) => $p->amount - $p->paid),
                'low_stock_count' => $this->lowStock()->count(),
            ],
            'daily_sales' => $this->dailySales(),
            'aging' => $this->receivablesAging(),
            'best_sellers' => $this->bestSellers(),
            'low_stock' => $this->lowStock(),
            'recent_sales' => $this->recentSales()->take(5),
            'payables_due' => $payables->sortBy('due_date')->take(3)->values(),
            'recent_deliveries' => $this->recentDeliveries()->take(3),
        ];
    }

    /**
     * Sales totals for the last 7 days (line chart).
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public function dailySales(): array
    {
        return [
            'labels' => ['Dec 1', 'Dec 2', 'Dec 3', 'Dec 4', 'Dec 5', 'Dec 6', 'Dec 7'],
            'values' => [12450, 9800, 15320, 11040, 18760, 14200, 6590],
        ];
    }

    /**
     * Customer receivables by age (doughnut chart).
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public function receivablesAging(): array
    {
        return [
            'labels' => ['Current', '1–30 days', '31–60 days', '60+ days'],
            'values' => [23640, 14200, 6500, 1650],
        ];
    }

    public function bestSellers(): Collection
    {
        return SampleData::collect([
            ['product' => 'Engine Oil 10W-40 (1L)', 'quantity' => 86, 'revenue' => 27520.00],
            ['product' => 'Oil Filter', 'quantity' => 41, 'revenue' => 10660.00],
            ['product' => 'ATF Dexron III (1L)', 'quantity' => 33, 'revenue' => 11220.00],
            ['product' => 'Brake Pads (Front)', 'quantity' => 14, 'revenue' => 18900.00],
            ['product' => 'Wiper Blade 22"', 'quantity' => 12, 'revenue' => 4560.00],
        ]);
    }

    /**
     * Products at or below the low-stock threshold, lowest first.
     */
    public function lowStock(): Collection
    {
        return SampleData::collect([
            ['id' => 8, 'name' => 'Wiper Blade 22"', 'category' => 'Wiper Blades', 'stock' => 0],
            ['id' => 5, 'name' => 'Battery NS40 Maintenance-Free', 'category' => 'Batteries', 'stock' => 3],
            ['id' => 3, 'name' => 'Oil Filter', 'category' => 'Oil Filters', 'stock' => 4],
        ])->filter(fn ($p) => $p->stock <= self::LOW_STOCK_THRESHOLD)->values();
    }

    /**
     * Latest sales, newest first.
     */
    public function recentSales(): Collection
    {
        return SampleData::collect([
            ['id' => 148, 'reference' => 'SR-0148', 'date' => '2026-12-07 15:20', 'customer' => 'Walk-in', 'payment_type' => PaymentType::Cash, 'total' => 1280.00],
            ['id' => 147, 'reference' => 'SR-0147', 'date' => '2026-12-07 14:05', 'customer' => 'ABC Company', 'payment_type' => PaymentType::Credit, 'total' => 2700.00],
            ['id' => 146, 'reference' => 'SR-0146', 'date' => '2026-12-07 11:47', 'customer' => 'Walk-in', 'payment_type' => PaymentType::Cash, 'total' => 450.00],
            ['id' => 145, 'reference' => 'SR-0145', 'date' => '2026-12-07 10:30', 'customer' => 'Walk-in', 'payment_type' => PaymentType::Cash, 'total' => 760.00],
            ['id' => 144, 'reference' => 'SR-0144', 'date' => '2026-12-07 09:58', 'customer' => 'Garcia Hardware', 'payment_type' => PaymentType::Credit, 'total' => 760.00],
            ['id' => 143, 'reference' => 'SR-0143', 'date' => '2026-12-07 09:12', 'customer' => 'Walk-in', 'payment_type' => PaymentType::Cash, 'total' => 640.00],
            ['id' => 142, 'reference' => 'SR-0142', 'date' => '2026-12-06 15:40', 'customer' => 'Rizal Trucking', 'payment_type' => PaymentType::Credit, 'total' => 4210.00],
        ]);
    }

    /**
     * Customer balances (accounts receivable).
     */
    public function customerBalances(): Collection
    {
        return SampleData::collect([
            ['customer' => 'ABC Company', 'balance' => 15000.00, 'status' => BalanceStatus::Partial],
            ['customer' => 'Rizal Trucking', 'balance' => 22350.00, 'status' => BalanceStatus::Overdue],
            ['customer' => 'Garcia Hardware', 'balance' => 8640.00, 'status' => BalanceStatus::Unpaid],
        ]);
    }

    /**
     * Unpaid supplier invoices (accounts payable).
     */
    public function payablesDue(): Collection
    {
        return SampleData::collect([
            ['supplier' => 'Supplier B', 'invoice' => 'INV-B-8812', 'due_date' => '2027-01-05', 'amount' => 18960.00, 'paid' => 0.00, 'status' => BalanceStatus::Unpaid],
            ['supplier' => 'Supplier C', 'invoice' => 'INV-C-3391', 'due_date' => '2027-01-30', 'amount' => 30400.00, 'paid' => 5000.00, 'status' => BalanceStatus::Partial],
            ['supplier' => 'Supplier B', 'invoice' => 'INV-B-8701', 'due_date' => '2026-12-01', 'amount' => 9400.00, 'paid' => 0.00, 'status' => BalanceStatus::Overdue],
        ]);
    }

    /**
     * Latest supplier deliveries, newest first.
     */
    public function recentDeliveries(): Collection
    {
        return SampleData::collect([
            ['reference' => 'DR-0031', 'supplier' => 'Supplier B', 'date' => '2026-12-06', 'accepted' => 28, 'rejected' => 0],
            ['reference' => 'DR-0030', 'supplier' => 'Supplier A', 'date' => '2026-12-05', 'accepted' => 12, 'rejected' => 1],
            ['reference' => 'DR-0029', 'supplier' => 'Supplier C', 'date' => '2026-12-01', 'accepted' => 40, 'rejected' => 2],
        ]);
    }
}
