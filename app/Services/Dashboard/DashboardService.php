<?php

namespace App\Services\Dashboard;

use App\Enums\BalanceStatus;
use App\Enums\StockStatus;
use App\Services\Admin\SettingService;
use App\Services\Billing\CustomerService;
use App\Services\Inventory\ProductService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Sales\SaleService;
use App\Services\Sales\SalesFigures;
use App\Services\Suppliers\SupplierService;
use App\Support\Period;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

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
    public function __construct(
        private CustomerService $customers,
        private SaleService $sales,
        private SupplierService $suppliers,
        private ProductService $products,
        private PurchaseService $purchasing,
        private SalesFigures $figures,
        private SettingService $settings,
    ) {}

    /**
     * Everything the dashboard view needs, keyed by view variable name.
     *
     * @return array<string, mixed>
     */
    public function overview(?Period $period = null): array
    {
        $period ??= Period::preset('today');
        $receivables = $this->customerBalances();
        $payables = $this->payablesDue();
        $figures = $this->figures->between($period->from, $period->to);
        $daily = $this->dailySales($period);

        return [
            'period' => $period,
            'stats' => [
                'net_sales' => $figures['net'],
                'sales_count' => $figures['sales'],
                'gross_sales' => $figures['gross'],
                'discounts_and_refunds' => round($figures['discounts'] + $figures['refunds'], 2),
                'receivables' => $receivables->sum('balance'),
                'overdue_receivables' => $receivables->where('status', BalanceStatus::Overdue)->sum('balance'),
                'payables_due' => $payables->sum('balance'),
                'low_stock_count' => $this->lowStock()->count(),
            ],
            'daily_sales' => $daily,
            'pace' => $this->pace($daily),
            'aging' => $this->receivablesAging(),
            'best_sellers' => $this->bestSellers($period),
            'low_stock' => $this->lowStock(),
            'recent_sales' => $this->recentSales(),
            'payables_due' => $payables->take(3)->values(),
            'recent_deliveries' => $this->recentDeliveries(),
            // Backups are the owner's (admin_manage): other roles' database roles cannot read them.
            'backup' => Gate::allows('admin_manage') ? $this->lastBackup() : null,
        ];
    }

    /**
     * Net sales per day (line chart), from SalesFigures: the days of the
     * period, and at least the 7 days up to its end.
     *
     * @return array{labels: array<int, string>, values: array<int, float>, from: string, to: string}
     */
    public function dailySales(Period $period): array
    {
        [$from, $to] = $period->chartRange(7);

        return $this->figures->daily($from, $to) + ['from' => $from, 'to' => $to];
    }

    /**
     * The speedometer on the dashboard: net sales on the last day of the chart
     * compared with the best day in it (100% = as good as the best day).
     *
     * @param  array{labels: array<int, string>, values: array<int, float>}  $daily
     * @return array{day: string, value: float, best_day: string, best: float, percent: int}
     */
    public function pace(array $daily): array
    {
        $values = array_values($daily['values']);
        $labels = array_values($daily['labels']);
        $last = array_key_last($values);
        $best = $values === [] ? 0.0 : max($values);
        $bestAt = $best > 0 ? array_search($best, $values, true) : $last;

        return [
            'day' => $labels[$last] ?? '',
            'value' => (float) ($values[$last] ?? 0),
            'best_day' => $labels[$bestAt] ?? '',
            'best' => (float) $best,
            'percent' => $best > 0 ? (int) round(($values[$last] ?? 0) / $best * 100) : 0,
        ];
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
     * The five most-sold products in the period, from SalesFigures (the same
     * list as the Sales & Profit report's "Products sold").
     */
    public function bestSellers(Period $period): Collection
    {
        return $this->figures->byProduct($period->from, $period->to)->take(5)->values();
    }

    /**
     * FR-ADM-11: the last successful backup and whether the owner should be
     * reminded (none within Settings > Security's backup reminder days).
     * Backups happen in real time, so this uses now(), not the sample today.
     *
     * @return object{at: ?Carbon, days: ?int, reminder_days: int, due: bool}
     */
    public function lastBackup(): object
    {
        $at = DB::table('backups')->where('status', 'completed')->max('finished_at');
        $at = $at === null ? null : Carbon::parse($at);
        $reminderDays = (int) $this->settings->value('security', 'backup_reminder_days', 7);
        $days = $at === null ? null : (int) $at->copy()->startOfDay()->diffInDays(now()->startOfDay());

        return (object) [
            'at' => $at,
            'days' => $days,
            'reminder_days' => $reminderDays,
            'due' => $at === null || $days >= $reminderDays,
        ];
    }

    /**
     * Inventory products at or below their own low-stock level, lowest stock first.
     */
    public function lowStock(): Collection
    {
        return $this->products->list()
            ->filter(fn ($p) => StockStatus::isLow($p->stock, $p->low_stock_level))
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
     * Latest supplier deliveries, newest first, from Purchasing.
     */
    public function recentDeliveries(): Collection
    {
        return $this->purchasing->recentDeliveries(3);
    }
}
