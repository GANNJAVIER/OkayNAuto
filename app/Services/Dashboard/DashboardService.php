<?php

namespace App\Services\Dashboard;

use App\Enums\BalanceStatus;
use App\Services\Billing\CustomerService;
use App\Services\Inventory\ProductService;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Sales\SaleService;
use App\Services\Supplier\SupplierService;

/**
 * Aggregates the dashboard overview from the module services.
 */
class DashboardService
{
    public function __construct(
        private ProductService $products,
        private SaleService $sales,
        private CustomerService $customers,
        private SupplierService $suppliers,
        private PurchaseOrderService $purchaseOrders,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        $payables = $this->suppliers->payables()->where('status', '!=', BalanceStatus::Paid);
        $customers = $this->customers->all();

        return [
            'stats' => [
                'sales_today' => 6590.00,
                'transactions_today' => 6,
                'receivables' => $customers->sum('balance'),
                'overdue_receivables' => $customers->where('status', BalanceStatus::Overdue)->sum('balance'),
                'payables_due' => $payables->sum(fn ($p) => $p->amount - $p->paid),
                'low_stock_count' => $this->products->lowStock()->count(),
            ],
            'daily_sales' => $this->sales->dailyTotals(),
            'best_sellers' => $this->sales->bestSellers(),
            'low_stock' => $this->products->lowStock(),
            'recent_sales' => $this->sales->all()->take(5),
            'recent_deliveries' => $this->purchaseOrders->deliveries()->take(3),
            'payables_due' => $payables->sortBy('due_date')->take(3),
            'aging' => $this->customers->aging(),
        ];
    }
}
