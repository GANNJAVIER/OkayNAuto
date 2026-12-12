<?php

namespace App\Services\Reports;

use App\Enums\StockStatus;
use App\Services\Billing\CustomerService;
use App\Services\Billing\Ledger;
use App\Services\Billing\PaymentService;
use App\Services\Billing\StatementService;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockCountService;
use App\Services\Inventory\StockMovementService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierReturnService;
use App\Services\Sales\ReturnService;
use App\Services\Sales\SalesFigures;
use App\Services\Suppliers\SupplierCostService;
use App\Services\Suppliers\SupplierService;
use App\Support\Format;
use App\Support\Period;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The Reports module. Like the dashboard it owns no records: every report
 * reads the service of the module that owns the data, so a report always
 * matches that module's own screens. Sales numbers come only from
 * SalesFigures (CONVENTIONS section 11).
 *
 * page() returns, for one category: stat cards, an optional chart and the
 * report tables (Report objects) shown, printed and exported alike.
 */
class ReportService
{
    /**
     * Report categories, in menu order. period: range (period picker),
     * month (month-end picker) or none (as of today).
     */
    public const CATEGORIES = [
        'sales' => ['title' => 'Sales & Profit', 'icon' => 'graph-up-arrow', 'period' => 'range',
            'about' => 'Net sales after discounts and refunds, cost and gross profit by day, week or month; products sold; cash and credit; refunds.'],
        'inventory' => ['title' => 'Inventory', 'icon' => 'box-seam', 'period' => 'range',
            'about' => 'Current stock and its value, low stock, stock movements and physical count variances.'],
        'purchasing' => ['title' => 'Purchasing', 'icon' => 'cart-plus', 'period' => 'range',
            'about' => 'Purchases by supplier, purchase orders, deliveries and supplier returns.'],
        'suppliers' => ['title' => 'Suppliers', 'icon' => 'truck', 'period' => 'none',
            'about' => 'Supplier list with balances, price comparison, and unpaid invoices by due date.'],
        'receivables' => ['title' => 'Receivables', 'icon' => 'people', 'period' => 'range',
            'about' => 'Customer balances, aging, payment history and collections.'],
        'billing' => ['title' => 'Billing', 'icon' => 'file-earmark-text', 'period' => 'month',
            'about' => 'Month-end statements of account for every credit customer.'],
    ];

    /** Sales report grouping choices. */
    public const GROUPS = ['day' => 'By day', 'week' => 'By week', 'month' => 'By month'];

    public function __construct(
        private SalesFigures $figures,
        private ReturnService $returns,
        private ProductService $products,
        private StockMovementService $movements,
        private StockCountService $counts,
        private PurchaseService $purchasing,
        private SupplierReturnService $supplierReturns,
        private SupplierService $suppliers,
        private SupplierCostService $costs,
        private CustomerService $customers,
        private Ledger $ledger,
        private PaymentService $payments,
        private StatementService $statements,
    ) {}

    public static function exists(string $category): bool
    {
        return isset(self::CATEGORIES[$category]);
    }

    /**
     * Everything one category page shows.
     *
     * @param  array{by?: ?string, month?: ?string}  $options
     * @return array{stats: array<int, array<string, mixed>>, chart: ?array<string, mixed>, reports: array<string, Report>, options: array<string, mixed>}
     */
    public function page(string $category, Period $period, array $options = []): array
    {
        return match ($category) {
            'sales' => $this->sales($period, $options['by'] ?? null),
            'inventory' => $this->inventory($period),
            'purchasing' => $this->purchasing($period),
            'suppliers' => $this->suppliers(),
            'receivables' => $this->receivables($period),
            'billing' => $this->billing($options['month'] ?? null),
        };
    }

    /**
     * Headline figures for the reports overview: this month so far.
     *
     * @return array<string, float>
     */
    public function overview(): array
    {
        $month = Period::preset('month');
        $figures = $this->figures->between($month->from, $month->to);

        return [
            'net_sales' => $figures['net'],
            'profit' => $figures['profit'],
            'margin' => $figures['margin'],
            'receivables' => round($this->customers->balances()->sum('balance'), 2),
            'payables' => round($this->suppliers->payables(['status' => 'open'])->sum('balance'), 2),
            'stock_value' => round($this->products->list()->sum(fn ($p) => $p->cost * $p->stock), 2),
        ];
    }

    /**
     * The grouping used when none is picked: days for up to a month, weeks up
     * to three months, months after that.
     */
    public static function defaultGroup(Period $period): string
    {
        $days = Carbon::parse($period->from)->diffInDays(Carbon::parse($period->to)) + 1;

        return $days <= 31 ? 'day' : ($days <= 92 ? 'week' : 'month');
    }

    // ---- Sales & Profit -------------------------------------------------

    private function sales(Period $period, ?string $by): array
    {
        $by = isset(self::GROUPS[$by ?? '']) ? $by : self::defaultGroup($period);
        $total = $this->figures->between($period->from, $period->to);
        $parts = $this->figures->breakdown($period->from, $period->to, $by);
        // By day, the table leaves out days with no sales and no refunds (a year would
        // otherwise list every quiet day); the chart keeps them, and totals are unchanged.
        $rows = $by === 'day' ? $parts->filter(fn ($p) => $p->sales > 0 || $p->refunds > 0)->values() : $parts;
        $quiet = $parts->count() - $rows->count();
        $products = $this->figures->byProduct($period->from, $period->to);
        $types = $this->figures->byPaymentType($period->from, $period->to);
        $returns = $this->returns->list(['from' => $period->from, 'to' => $period->to]);
        $money = fn (string $label, bool $owner = false) => Report::column($label, 'money', $owner);

        return [
            'stats' => [
                $this->stat('Net sales', $total['net'], 'money', 'cash-stack', 'success', $total['sales'].' '.str('sale')->plural($total['sales'])),
                $this->stat('Discounts & refunds', $total['discounts'] + $total['refunds'], 'money', 'arrow-counterclockwise', 'warning',
                    'From '.Format::money($total['gross']).' gross sales'),
                $this->stat('Cost of goods sold', $total['cost'], 'money', 'box-seam', 'primary', 'At the cost stored on each sale', owner: true),
                $this->stat('Gross profit', $total['profit'], 'money', 'graph-up-arrow', 'success',
                    $total['margin'] === null ? 'No sales' : Format::number($total['margin'], 1).'% of net sales', owner: true),
            ],
            'chart' => [
                'title' => 'Net sales '.mb_strtolower(self::GROUPS[$by]),
                'type' => 'bar',
                'labels' => $parts->pluck('short')->all(),
                'datasets' => [
                    ['label' => 'Net sales', 'data' => $parts->pluck('net')->all()],
                    ['label' => 'Gross profit', 'data' => $parts->pluck('profit')->all()],
                ],
            ],
            'options' => ['by' => $by],
            'reports' => $this->keyed([
                new Report('summary', 'Sales and profit '.mb_strtolower(self::GROUPS[$by]), [
                    'label' => Report::column(['day' => 'Day', 'week' => 'Week', 'month' => 'Month'][$by]),
                    'sales' => Report::column('Sales', 'int'),
                    'gross' => $money('Gross sales'),
                    'discounts' => $money('Discounts'),
                    'refunds' => $money('Refunds'),
                    'net' => $money('Net sales'),
                    'cost' => $money('Cost', true),
                    'profit' => $money('Gross profit', true),
                    'margin' => Report::column('Margin', 'percent', true),
                ], $rows->map(fn ($p) => (array) $p), $total,
                    'Net sales = gross sales − discounts − refunds. A refund counts on the day of the return. Cancelled sales do not count.'
                    .($quiet > 0 ? ' '.$quiet.' '.str('day')->plural($quiet).' with no sales '.($quiet === 1 ? 'is' : 'are').' not listed.' : '')),

                new Report('products', 'Products sold (best sellers first)', [
                    'product' => Report::column('Product'),
                    'sku' => Report::column('SKU', 'code'),
                    'quantity' => Report::column('Qty sold', 'int'),
                    'unit' => Report::column('Unit'),
                    'sales' => $money('Sales'),
                    'cost' => $money('Cost', true),
                    'profit' => $money('Profit', true),
                ], $products->map(fn ($p) => (array) $p + ['_link' => route('inventory.products.show', $p->product_id)]),
                    ['sales' => $products->sum('sales'), 'cost' => $products->sum('cost'), 'profit' => round($products->sum('profit'), 2)],
                    'At the prices on each receipt, before sale-wide discounts and refunds (shown in the table above).'),

                new Report('payment-types', 'Cash and credit sales', [
                    'type' => Report::column('Payment type'),
                    'sales' => Report::column('Sales', 'int'),
                    'amount' => $money('Amount'),
                ], $types->map(fn ($t) => (array) $t),
                    ['sales' => $types->sum('sales'), 'amount' => round($types->sum('amount'), 2)],
                    'After discounts, before refunds. Credit sales are collected through Customers & Billing.'),

                new Report('refunds', 'Returns and exchanges', [
                    'number' => Report::column('Return', 'code'),
                    'date' => Report::column('Date', 'datetime'),
                    'sale_number' => Report::column('Receipt', 'code'),
                    'customer' => Report::column('Customer'),
                    'items' => Report::column('Items'),
                    'refund_total' => $money('Refund'),
                ], $returns->map(fn ($r) => [
                    'date' => $r->date, 'number' => $r->number, 'sale_number' => $r->sale_number, 'customer' => $r->customer,
                    'items' => $r->items->map(fn ($i) => $i->name.' ×'.$i->quantity.' ('.$i->resolution->label().')')->implode('; '),
                    'refund_total' => $r->refund_total, '_link' => route('sales.returns.show', $r->id),
                ]), ['refund_total' => round($returns->sum('refund_total'), 2)], empty: 'No returns in these dates.'),
            ]),
        ];
    }

    // ---- Inventory ------------------------------------------------------

    private function inventory(Period $period): array
    {
        $products = $this->products->list()->sortBy('name')->values();
        $low = $products->filter(fn ($p) => StockStatus::isLow($p->stock))->sortBy('stock')->values();
        $movements = $this->movements->list(['from' => $period->from, 'to' => $period->to]);
        $counts = $this->counts->list()->filter(fn ($c) => $c->completed_at && $c->date >= $period->from && $c->date <= $period->to);
        $variances = $counts->flatMap(fn ($c) => $c->lines->where('variance', '!=', 0)->map(fn ($l) => [
            'date' => $c->date, 'reference' => $c->reference, 'product' => $l->product, 'sku' => $l->sku,
            'recorded' => $l->recorded, 'counted' => $l->counted, 'variance' => $l->variance, 'variance_value' => $l->variance_value,
            '_link' => route('inventory.counts.show', $c->id),
        ]))->values();
        $value = round($products->sum(fn ($p) => $p->cost * $p->stock), 2);
        $byProduct = $movements->groupBy('product_id')->map(fn ($rows) => [
            'product' => $rows->first()->product, 'sku' => $rows->first()->sku, 'unit' => $rows->first()->unit,
            'in' => $rows->where('quantity', '>', 0)->sum('quantity'),
            'out' => -$rows->where('quantity', '<', 0)->sum('quantity'),
            'net' => $rows->sum('quantity'),
            '_link' => route('inventory.products.show', $rows->first()->product_id),
        ])->sortBy('product')->values();

        return [
            'stats' => [
                $this->stat('Products', $products->count(), 'int', 'box-seam', 'primary', $products->sum('stock').' items on hand'),
                $this->stat('Stock value at cost', $value, 'money', 'cash-stack', 'success', 'As of today', owner: true),
                $this->stat('Low-stock items', $low->count(), 'int', 'exclamation-triangle', 'danger', config('okaynauto.low_stock_level').' or fewer on hand'),
                $this->stat('Stock movements', $movements->count(), 'int', 'arrow-left-right', 'warning', 'In these dates'),
            ],
            'chart' => null,
            'options' => [],
            'reports' => $this->keyed([
                new Report('stock', 'Current stock (as of today)', [
                    'sku' => Report::column('SKU', 'code'),
                    'name' => Report::column('Product'),
                    'category' => Report::column('Category'),
                    'stock' => Report::column('On hand', 'int'),
                    'unit' => Report::column('Unit'),
                    'cost' => Report::column('Unit cost', 'money', true),
                    'value' => Report::column('Value at cost', 'money', true),
                    'price' => Report::column('Selling price', 'money'),
                    'status' => Report::column('Status'),
                ], $products->map(fn ($p) => ['sku' => $p->sku, 'name' => $p->name, 'category' => $p->category, 'stock' => $p->stock,
                    'unit' => $p->unit, 'cost' => $p->cost, 'value' => round($p->cost * $p->stock, 2), 'price' => $p->price, 'status' => $p->status,
                    '_link' => route('inventory.products.show', $p->id)]),
                    ['value' => $value], 'The date picker does not change this table: it is the stock on hand now.'),

                new Report('low-stock', 'Low stock', [
                    'sku' => Report::column('SKU', 'code'),
                    'name' => Report::column('Product'),
                    'category' => Report::column('Category'),
                    'stock' => Report::column('On hand', 'int'),
                    'unit' => Report::column('Unit'),
                    'status' => Report::column('Status'),
                ], $low->map(fn ($p) => ['sku' => $p->sku, 'name' => $p->name, 'category' => $p->category, 'stock' => $p->stock,
                    'unit' => $p->unit, 'status' => $p->status, '_link' => route('inventory.products.show', $p->id)]),
                    note: 'Products with '.config('okaynauto.low_stock_level').' or fewer on hand, lowest first.', empty: 'All stock levels are fine.'),

                new Report('movement-totals', 'Stock in and out by product', [
                    'product' => Report::column('Product'),
                    'sku' => Report::column('SKU', 'code'),
                    'in' => Report::column('In', 'int'),
                    'out' => Report::column('Out', 'int'),
                    'net' => Report::column('Net change', 'int'),
                    'unit' => Report::column('Unit'),
                ], $byProduct, ['in' => $byProduct->sum('in'), 'out' => $byProduct->sum('out'), 'net' => $byProduct->sum('net')], empty: 'No stock movements in these dates.'),

                new Report('movements', 'Stock movements', [
                    'date' => Report::column('Date', 'datetime'),
                    'type' => Report::column('Type'),
                    'reference' => Report::column('Reference', 'code'),
                    'product' => Report::column('Product'),
                    'quantity' => Report::column('Qty', 'int'),
                    'unit' => Report::column('Unit'),
                    'user' => Report::column('By'),
                ], $movements->map(fn ($m) => ['date' => $m->date, 'type' => $m->type, 'reference' => $m->reference, 'product' => $m->product,
                    'quantity' => $m->quantity, 'unit' => $m->unit, 'user' => $m->user]), empty: 'No stock movements in these dates.'),

                new Report('count-variances', 'Physical count variances', [
                    'reference' => Report::column('Count', 'code'),
                    'date' => Report::column('Date', 'date'),
                    'product' => Report::column('Product'),
                    'sku' => Report::column('SKU', 'code'),
                    'recorded' => Report::column('Recorded', 'int'),
                    'counted' => Report::column('Counted', 'int'),
                    'variance' => Report::column('Variance', 'int'),
                    'variance_value' => Report::column('Value', 'money', true),
                ], $variances, ['variance' => $variances->sum('variance'), 'variance_value' => round($variances->sum('variance_value'), 2)],
                    'Completed counts only. A negative variance is stock that was missing.', 'No count differences in these dates.'),
            ]),
        ];
    }

    // ---- Purchasing -----------------------------------------------------

    private function purchasing(Period $period): array
    {
        $inRange = fn ($record) => substr($record->date, 0, 10) >= $period->from && substr($record->date, 0, 10) <= $period->to;
        $orders = $this->purchasing->orders()->filter($inRange)->values();
        $deliveries = $this->purchasing->deliveries(['from' => $period->from, 'to' => $period->to]);
        $returns = $this->supplierReturns->list()->filter($inRange)->values();
        $open = $this->purchasing->orders()->filter(fn ($o) => $o->outstanding_qty > 0 && ! $o->cancellation);

        $bySupplier = $orders->pluck('supplier')->merge($deliveries->pluck('supplier'))->unique()->sort()->values()
            ->map(fn ($name) => [
                'supplier' => $name,
                'orders' => $orders->where('supplier', $name)->count(),
                'ordered_value' => round($orders->where('supplier', $name)->sum('ordered_value'), 2),
                'deliveries' => $deliveries->where('supplier', $name)->count(),
                'received' => round($deliveries->where('supplier', $name)->sum('invoice_total'), 2),
                'rejected' => $deliveries->where('supplier', $name)->sum('rejected'),
            ]);

        return [
            'stats' => [
                $this->stat('Ordered', $orders->sum('ordered_value'), 'money', 'cart-plus', 'primary', $orders->count().' purchase '.str('order')->plural($orders->count())),
                $this->stat('Received (invoiced)', $deliveries->sum('invoice_total'), 'money', 'truck', 'success', $deliveries->count().' '.str('delivery')->plural($deliveries->count())),
                $this->stat('Items rejected', $deliveries->sum('rejected'), 'int', 'x-octagon', 'danger', 'On delivery'),
                $this->stat('Still to arrive', $open->sum('outstanding_value'), 'money', 'hourglass-split', 'warning', $open->count().' open '.str('order')->plural($open->count()).', as of today'),
            ],
            'chart' => null,
            'options' => [],
            'reports' => $this->keyed([
                new Report('by-supplier', 'Purchases by supplier', [
                    'supplier' => Report::column('Supplier'),
                    'orders' => Report::column('Orders', 'int'),
                    'ordered_value' => Report::column('Ordered', 'money'),
                    'deliveries' => Report::column('Deliveries', 'int'),
                    'received' => Report::column('Received (invoiced)', 'money'),
                    'rejected' => Report::column('Rejected items', 'int'),
                ], $bySupplier, [
                    'orders' => $bySupplier->sum('orders'), 'ordered_value' => round($bySupplier->sum('ordered_value'), 2),
                    'deliveries' => $bySupplier->sum('deliveries'), 'received' => round($bySupplier->sum('received'), 2), 'rejected' => $bySupplier->sum('rejected'),
                ], empty: 'No purchases in these dates.'),

                new Report('orders', 'Purchase orders', [
                    'number' => Report::column('Order', 'code'),
                    'date' => Report::column('Date', 'date'),
                    'supplier' => Report::column('Supplier'),
                    'status' => Report::column('Status'),
                    'ordered_qty' => Report::column('Ordered', 'int'),
                    'accepted_qty' => Report::column('Received', 'int'),
                    'rejected_qty' => Report::column('Rejected', 'int'),
                    'ordered_value' => Report::column('Order value', 'money'),
                    'outstanding_value' => Report::column('Still to arrive', 'money'),
                ], $orders->map(fn ($o) => ['number' => $o->number, 'date' => $o->date, 'supplier' => $o->supplier, 'status' => $o->status,
                    'ordered_qty' => $o->ordered_qty, 'accepted_qty' => $o->accepted_qty, 'rejected_qty' => $o->rejected_qty,
                    'ordered_value' => $o->ordered_value, 'outstanding_value' => $o->outstanding_value, '_link' => route('purchasing.orders.show', $o->id)]),
                    ['ordered_qty' => $orders->sum('ordered_qty'), 'accepted_qty' => $orders->sum('accepted_qty'), 'rejected_qty' => $orders->sum('rejected_qty'),
                        'ordered_value' => round($orders->sum('ordered_value'), 2), 'outstanding_value' => round($orders->sum('outstanding_value'), 2)],
                    empty: 'No purchase orders in these dates.'),

                new Report('deliveries', 'Deliveries received', [
                    'number' => Report::column('Delivery', 'code'),
                    'date' => Report::column('Date', 'datetime'),
                    'order_number' => Report::column('Order', 'code'),
                    'supplier' => Report::column('Supplier'),
                    'invoice' => Report::column('Invoice', 'code'),
                    'accepted' => Report::column('Accepted', 'int'),
                    'rejected' => Report::column('Rejected', 'int'),
                    'invoice_total' => Report::column('Invoice total', 'money'),
                ], $deliveries->map(fn ($d) => ['number' => $d->number, 'date' => $d->date, 'order_number' => $d->order_number, 'supplier' => $d->supplier,
                    'invoice' => $d->invoice, 'accepted' => $d->accepted, 'rejected' => $d->rejected, 'invoice_total' => $d->invoice_total,
                    '_link' => route('purchasing.deliveries.show', $d->id)]),
                    ['accepted' => $deliveries->sum('accepted'), 'rejected' => $deliveries->sum('rejected'), 'invoice_total' => round($deliveries->sum('invoice_total'), 2)],
                    empty: 'No deliveries in these dates.'),

                new Report('returns', 'Supplier returns', [
                    'number' => Report::column('Return', 'code'),
                    'date' => Report::column('Date', 'datetime'),
                    'delivery_number' => Report::column('Delivery', 'code'),
                    'supplier' => Report::column('Supplier'),
                    'quantity' => Report::column('Qty', 'int'),
                    'value' => Report::column('Value', 'money'),
                    'resolution' => Report::column('Resolution'),
                    'status' => Report::column('Status'),
                ], $returns->map(fn ($r) => ['number' => $r->number, 'date' => $r->date, 'delivery_number' => $r->delivery_number, 'supplier' => $r->supplier,
                    'quantity' => $r->quantity, 'value' => $r->value, 'resolution' => ucfirst($r->resolution), 'status' => $r->status,
                    '_link' => route('purchasing.returns.show', $r->id)]),
                    ['quantity' => $returns->sum('quantity'), 'value' => round($returns->sum('value'), 2)], empty: 'No supplier returns in these dates.'),
            ]),
        ];
    }

    // ---- Suppliers ------------------------------------------------------

    private function suppliers(): array
    {
        $suppliers = $this->suppliers->suppliers()->sortBy('name')->values();
        $open = $this->suppliers->payables(['status' => 'open'])->sortBy('due_date')->values();
        $compare = $this->costs->priceComparison()->sortBy('name')->values();
        $overdue = $open->where('days_left', '<', 0);
        $dueSoon = $open->where('days_left', '>=', 0)->where('days_left', '<=', 7);

        return [
            'stats' => [
                $this->stat('Active suppliers', $suppliers->filter(fn ($s) => $s->status->value === 'active')->count(), 'int', 'truck', 'primary', $suppliers->count().' in all'),
                $this->stat('Unpaid invoices', $open->sum('balance'), 'money', 'receipt', 'warning', $open->count().' '.str('invoice')->plural($open->count())),
                $this->stat('Overdue', $overdue->sum('balance'), 'money', 'exclamation-octagon', 'danger', $overdue->count().' past the due date'),
                $this->stat('Due in 7 days', $dueSoon->sum('balance'), 'money', 'calendar-event', 'success', $dueSoon->count().' '.str('invoice')->plural($dueSoon->count())),
            ],
            'chart' => null,
            'options' => [],
            'reports' => $this->keyed([
                new Report('payables', 'Unpaid invoices by due date', [
                    'invoice' => Report::column('Invoice', 'code'),
                    'supplier' => Report::column('Supplier'),
                    'invoice_date' => Report::column('Invoice date', 'date'),
                    'due_date' => Report::column('Due', 'date'),
                    'days_left' => Report::column('Days left', 'int'),
                    'amount' => Report::column('Amount', 'money'),
                    'paid' => Report::column('Paid', 'money'),
                    'balance' => Report::column('Balance', 'money'),
                    'status' => Report::column('Status'),
                ], $open->map(fn ($p) => ['invoice' => $p->invoice, 'supplier' => $p->supplier, 'invoice_date' => $p->invoice_date, 'due_date' => $p->due_date,
                    'days_left' => $p->days_left, 'amount' => $p->amount, 'paid' => $p->paid, 'balance' => $p->balance, 'status' => $p->status,
                    '_link' => route('suppliers.payables.show', $p->id)]),
                    ['amount' => round($open->sum('amount'), 2), 'paid' => round($open->sum('paid'), 2), 'balance' => round($open->sum('balance'), 2)],
                    'Earliest due first. A negative number of days is how long it is overdue.', 'Every supplier invoice is paid.'),

                new Report('suppliers', 'Supplier list', [
                    'code' => Report::column('Code', 'code'),
                    'name' => Report::column('Supplier'),
                    'payment_term' => Report::column('Payment terms'),
                    'status' => Report::column('Status'),
                    'phone' => Report::column('Phone'),
                    'open_invoices' => Report::column('Unpaid invoices', 'int'),
                    'balance' => Report::column('Balance', 'money'),
                    'overdue' => Report::column('Overdue', 'money'),
                ], $suppliers->map(fn ($s) => ['code' => $s->code, 'name' => $s->name, 'payment_term' => $s->payment_term, 'status' => $s->status,
                    'phone' => $s->phone, 'open_invoices' => $s->open_invoices, 'balance' => $s->balance, 'overdue' => $s->overdue,
                    '_link' => route('suppliers.show', $s->id)]),
                    ['open_invoices' => $suppliers->sum('open_invoices'), 'balance' => round($suppliers->sum('balance'), 2), 'overdue' => round($suppliers->sum('overdue'), 2)]),

                new Report('price-comparison', 'Price comparison', [
                    'name' => Report::column('Product'),
                    'sku' => Report::column('SKU', 'code'),
                    'category' => Report::column('Category'),
                    'best' => Report::column('Lowest-cost supplier'),
                    'lowest' => Report::column('Lowest cost', 'money'),
                    'highest' => Report::column('Highest cost', 'money'),
                    'difference' => Report::column('Difference', 'money'),
                    'suppliers' => Report::column('Suppliers', 'int'),
                ], $compare->map(fn ($p) => ['name' => $p->name, 'sku' => $p->sku, 'category' => $p->category,
                    'best' => $p->offers->firstWhere('is_lowest', true)?->supplier, 'lowest' => $p->lowest, 'highest' => $p->highest,
                    'difference' => $p->lowest === null ? null : round($p->highest - $p->lowest, 2), 'suppliers' => $p->offers->count(),
                    '_link' => route('suppliers.comparison.index', ['q' => $p->sku])]),
                    note: "Each supplier's cost is its latest delivery or a newer quote."),
            ]),
        ];
    }

    // ---- Receivables ----------------------------------------------------

    private function receivables(Period $period): array
    {
        $customers = $this->customers->list()->sortBy('name')->values();
        $open = $this->ledger->receipts()->where('balance', '>', 0);
        $aging = $this->customers->aging($open);
        $payments = $this->payments->list(['from' => $period->from, 'to' => $period->to]);
        $buckets = ['current', 'days_30', 'days_60', 'days_over'];

        $agingRows = $open->groupBy('customer_id')->map(function (Collection $receipts) use ($buckets) {
            $values = $this->customers->aging($receipts)['values'];

            return ['customer' => $receipts->first()->customer, ...array_combine($buckets, $values), 'total' => round(array_sum($values), 2),
                '_link' => route('billing.customers.show', $receipts->first()->customer_id)];
        })->sortBy('customer')->values();

        $collections = $payments->groupBy(fn ($p) => $p->method->value)->map(fn ($rows) => [
            'method' => $rows->first()->method, 'payments' => $rows->count(), 'amount' => round($rows->sum('amount'), 2),
        ])->values();

        return [
            'stats' => [
                $this->stat('Customer receivables', $customers->sum('balance'), 'money', 'people', 'primary', $customers->where('balance', '>', 0)->count().' customers owe'),
                $this->stat('Overdue', $customers->sum('overdue'), 'money', 'exclamation-octagon', 'danger', $customers->where('credit_hold', true)->count().' on credit hold'),
                $this->stat('Collected', $payments->sum('amount'), 'money', 'cash-coin', 'success', $payments->count().' '.str('payment')->plural($payments->count()).' in these dates'),
                $this->stat('Paid ahead', $customers->sum('advance'), 'money', 'piggy-bank', 'warning', 'Advances not yet used'),
            ],
            'chart' => ['title' => 'Receivables aging (as of today)', 'type' => 'doughnut', 'labels' => $aging['labels'], 'datasets' => [['data' => $aging['values']]]],
            'options' => [],
            'reports' => $this->keyed([
                new Report('balances', 'Customer balances (as of today)', [
                    'name' => Report::column('Customer'),
                    'credit_limit' => Report::column('Credit limit', 'money'),
                    'balance' => Report::column('Balance', 'money'),
                    'overdue' => Report::column('Overdue', 'money'),
                    'days_overdue' => Report::column('Days overdue', 'int'),
                    'advance' => Report::column('Paid ahead', 'money'),
                    'available_credit' => Report::column('Available credit', 'money'),
                    'status' => Report::column('Status'),
                ], $customers->map(fn ($c) => ['name' => $c->name, 'credit_limit' => $c->credit_limit, 'balance' => $c->balance, 'overdue' => $c->overdue,
                    'days_overdue' => $c->days_overdue, 'advance' => $c->advance, 'available_credit' => $c->available_credit,
                    'status' => $c->credit_hold ? 'Credit hold' : $c->status, '_link' => route('billing.customers.show', $c->id)]),
                    ['balance' => round($customers->sum('balance'), 2), 'overdue' => round($customers->sum('overdue'), 2), 'advance' => round($customers->sum('advance'), 2)]),

                new Report('aging', 'Aging by customer (as of today)', [
                    'customer' => Report::column('Customer'),
                    'current' => Report::column($aging['labels'][0], 'money'),
                    'days_30' => Report::column($aging['labels'][1], 'money'),
                    'days_60' => Report::column($aging['labels'][2], 'money'),
                    'days_over' => Report::column($aging['labels'][3], 'money'),
                    'total' => Report::column('Total', 'money'),
                ], $agingRows, array_combine($buckets, $aging['values']) + ['total' => round(array_sum($aging['values']), 2)],
                    'Unpaid receipts by days past their due date.', 'No customer owes anything.'),

                new Report('payments', 'Payment history', [
                    'reference' => Report::column('Receipt no.', 'code'),
                    'date' => Report::column('Date', 'date'),
                    'customer' => Report::column('Customer'),
                    'method' => Report::column('Method'),
                    'amount' => Report::column('Amount', 'money'),
                    'applied' => Report::column('Applied to receipts', 'money'),
                    'advance' => Report::column('Paid ahead', 'money'),
                    'received_by' => Report::column('Received by'),
                ], $payments->map(fn ($p) => ['date' => $p->date, 'reference' => $p->reference, 'customer' => $p->customer, 'method' => $p->method,
                    'amount' => $p->amount, 'applied' => $p->applied, 'advance' => $p->advance, 'received_by' => $p->received_by,
                    '_link' => route('billing.payments.show', $p->id)]),
                    ['amount' => round($payments->sum('amount'), 2), 'applied' => round($payments->sum('applied'), 2), 'advance' => round($payments->sum('advance'), 2)],
                    empty: 'No payments in these dates.'),

                new Report('collections', 'Collections by payment method', [
                    'method' => Report::column('Method'),
                    'payments' => Report::column('Payments', 'int'),
                    'amount' => Report::column('Amount', 'money'),
                ], $collections, ['payments' => $collections->sum('payments'), 'amount' => round($collections->sum('amount'), 2)], empty: 'No payments in these dates.'),
            ]),
        ];
    }

    // ---- Billing --------------------------------------------------------

    private function billing(?string $month): array
    {
        $months = $this->statements->months();
        $month = is_string($month) && isset($months[$month]) ? $month : array_key_first($months);
        $period = $this->statements->period('final', $month, null);
        $statements = $this->statements->list($period)->sortBy('customer')->values();

        return [
            'stats' => [
                $this->stat('Statements', $statements->count(), 'int', 'file-earmark-text', 'primary', $period['label']),
                $this->stat('Charges', $statements->sum('charges'), 'money', 'receipt', 'warning', 'Credit sales in the month'),
                $this->stat('Payments', $statements->sum('payments'), 'money', 'cash-coin', 'success', 'Received in the month'),
                $this->stat('Ending balances', $statements->sum('ending_balance'), 'money', 'people', 'danger', 'Due 7 days after month-end'),
            ],
            'chart' => null,
            'options' => ['month' => $month, 'months' => $months, 'label' => $period['label']],
            'reports' => $this->keyed([
                new Report('statements', 'Statements of account: '.$months[$month], [
                    'customer' => Report::column('Customer'),
                    'covers' => Report::column('Covers'),
                    'previous_balance' => Report::column('Previous balance', 'money'),
                    'charges' => Report::column('Charges', 'money'),
                    'payments' => Report::column('Payments', 'money'),
                    'ending_balance' => Report::column('Ending balance', 'money'),
                ], $statements->map(fn ($s) => ['customer' => $s->customer, 'covers' => $s->covers, 'previous_balance' => $s->previous_balance,
                    'charges' => $s->charges, 'payments' => $s->payments, 'ending_balance' => $s->ending_balance,
                    '_link' => route('billing.statements.show', [$s->customer_id, 'type' => 'final', 'month' => $month])]),
                    ['previous_balance' => round($statements->sum('previous_balance'), 2), 'charges' => round($statements->sum('charges'), 2),
                        'payments' => round($statements->sum('payments'), 2), 'ending_balance' => round($statements->sum('ending_balance'), 2)],
                    'Ending balance = previous balance + charges − payments. Open a customer to print their statement.', 'No credit customers had activity in this month.'),
            ]),
        ];
    }

    // ---- Helpers --------------------------------------------------------

    /**
     * @return array{label: string, value: float|int, type: string, icon: string, variant: string, hint: string, owner: bool}
     */
    private function stat(string $label, float|int $value, string $type, string $icon, string $variant, string $hint, bool $owner = false): array
    {
        return ['label' => $label, 'value' => is_float($value) ? round($value, 2) : $value, 'type' => $type,
            'icon' => $icon, 'variant' => $variant, 'hint' => $hint, 'owner' => $owner];
    }

    /**
     * @param  array<int, Report>  $reports
     * @return array<string, Report>
     */
    private function keyed(array $reports): array
    {
        return collect($reports)->keyBy('key')->all();
    }
}
