<?php

namespace App\Services\Dashboard;

use App\Enums\BalanceStatus;
use App\Services\Billing\CustomerService;
use App\Services\Inventory\ProductService;
use App\Services\Sales\SaleService;
use App\Services\Suppliers\SupplierService;
use Illuminate\Support\Collection;

/**
 * Data for the dashboard overview.
 *
 * The dashboard owns no records: sales, stock, receivables and payables come
 * from the services of the modules that own them, so the dashboard always
 * matches those modules. Keep the method names and returned shapes, so the
 * dashboard view does not change.
 */
class DashboardService
{
    /**
     * Placeholder low-stock threshold. The client has no minimum stock levels
     * yet; configurable thresholds are pending approval.
     */
    public const LOW_STOCK_THRESHOLD = 5;

    public function __construct(
        private CustomerService $customers,
        private SaleService $sales,
        private SupplierService $suppliers,
        private ProductService $products,
    ) {}

    /**
     * Everything the dashboard view needs, keyed by view variable name.
     *
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $receivables = $this->customerBalances();
        $payables = $this->payablesDue();
        $todaySales = $this->sales->today();

        return [
            'stats' => [
                'sales_today' => $todaySales->sum('total'),
                'transactions_today' => $todaySales->count(),
                'receivables' => $receivables->sum('balance'),
                'overdue_receivables' => $receivables->where('status', BalanceStatus::Overdue)->sum('balance'),
                'payables_due' => $payables->sum('balance'),
                'low_stock_count' => $this->lowStock()->count(),
            ],
            'daily_sales' => $this->dailySales(),
            'aging' => $this->receivablesAging(),
            'best_sellers' => $this->bestSellers(),
            'low_stock' => $this->lowStock(),
            'recent_sales' => $this->recentSales(),
            'payables_due' => $payables->take(3)->values(),
            'recent_deliveries' => $this->recentDeliveries(),
        ];
    }

    /**
     * Sales totals for the last 7 days (line chart), from Sales.
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public function dailySales(): array
    {
        return $this->sales->dailyTotals(7);
    }

    /**
     * Customer receivables by age (doughnut chart), from Customers & Billing.
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public function receivablesAging(): array
    {
        return $this->customers->aging();
    }

    /**
     * Most-sold products this month, from Sales.
     */
    public function bestSellers(): Collection
    {
        return $this->sales->bestSellers(5);
    }

    /**
     * Inventory products at or below the low-stock threshold, lowest stock first.
     */
    public function lowStock(): Collection
    {
        return $this->products->list()
            ->filter(fn ($p) => $p->stock <= self::LOW_STOCK_THRESHOLD)
            ->sortBy('stock')
            ->values();
    }

    /**
     * Latest sales, newest first, from Sales (so the dashboard always matches the sales history).
     */
    public function recentSales(): Collection
    {
        return $this->sales->recent(5);
    }

    /**
     * Customer balances (accounts receivable), from Customers & Billing.
     */
    public function customerBalances(): Collection
    {
        return $this->customers->balances();
    }

    /**
     * Unpaid supplier invoices (accounts payable), earliest due first, from Suppliers.
     */
    public function payablesDue(): Collection
    {
        return $this->suppliers->payables(['status' => 'open']);
    }

    /**
     * Latest supplier deliveries, newest first, from Suppliers (Purchasing later).
     */
    public function recentDeliveries(): Collection
    {
        return $this->suppliers->recentDeliveries(3);
    }
}
