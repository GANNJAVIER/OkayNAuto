<?php

namespace App\Services\Report;

use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Report catalogue and report data.
 *
 * Each category maps to a list of reports. Exports (print, PDF, Excel) and
 * date filters will be implemented when the backend is ready.
 */
class ReportService
{
    /**
     * @return array<string, array{label: string, icon: string, description: string, reports: array<int, string>}>
     */
    public function categories(): array
    {
        return [
            'inventory' => ['label' => 'Inventory', 'icon' => 'box-seam', 'description' => 'Stock levels, movements and count variances.', 'reports' => ['Current stock', 'Stock movements', 'Low-stock list', 'Count variance']],
            'purchasing' => ['label' => 'Purchasing', 'icon' => 'cart-plus', 'description' => 'Orders, deliveries and supplier returns.', 'reports' => ['Purchase orders', 'Deliveries', 'Supplier returns', 'Purchase history']],
            'supplier' => ['label' => 'Supplier', 'icon' => 'truck', 'description' => 'Supplier list, cost comparison and payables.', 'reports' => ['Supplier list', 'Price comparison', 'Unpaid invoices', 'Due dates']],
            'sales' => ['label' => 'Sales & Profit', 'icon' => 'graph-up-arrow', 'description' => 'Sales totals, best sellers and gross profit.', 'reports' => ['Daily sales', 'Weekly sales', 'Monthly sales', 'Best sellers', 'Gross profit']],
            'receivables' => ['label' => 'Receivables & Collections', 'icon' => 'cash-coin', 'description' => 'Customer balances, aging and collections.', 'reports' => ['Customer balances', 'Aging', 'Payment history', 'Collections']],
            'billing' => ['label' => 'Billing', 'icon' => 'file-earmark-text', 'description' => 'Monthly Statements of Account.', 'reports' => ['Monthly SOAs']],
        ];
    }

    /**
     * @return array{label: string, icon: string, description: string, reports: array<int, string>}
     */
    public function category(string $key): array
    {
        return $this->categories()[$key] ?? abort(404);
    }

    /**
     * Sample tabular preview for a report category.
     *
     * @return array{columns: array<int, string>, rows: Collection}
     */
    public function preview(string $key): array
    {
        return match ($key) {
            'inventory' => [
                'columns' => ['Product', 'Category', 'On hand', 'Cost value'],
                'rows' => SampleData::collect([
                    ['Engine Oil 10W-40 (1L)', 'Engine Oil & Lubricants', 48, '₱11,280.00'],
                    ['Oil Filter', 'Filters', 4, '₱720.00'],
                    ['Battery NS40 Maintenance-Free', 'Batteries', 3, '₱9,600.00'],
                ]),
            ],
            'sales' => [
                'columns' => ['Date', 'Transactions', 'Gross sales', 'Gross profit'],
                'rows' => SampleData::collect([
                    ['Dec 5, 2026', 14, '₱18,760.00', '₱4,920.00'],
                    ['Dec 6, 2026', 11, '₱14,200.00', '₱3,610.00'],
                    ['Dec 7, 2026', 6, '₱6,590.00', '₱1,700.00'],
                ]),
            ],
            default => [
                'columns' => ['Reference', 'Name', 'Date', 'Amount'],
                'rows' => SampleData::collect([
                    ['REF-0001', 'Sample record', 'Dec 1, 2026', '₱1,000.00'],
                    ['REF-0002', 'Sample record', 'Dec 2, 2026', '₱2,500.00'],
                ]),
            ],
        };
    }
}
