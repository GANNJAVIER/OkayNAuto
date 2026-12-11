<?php

namespace App\Services\Sales;

use App\Enums\PaymentType;
use App\Enums\SaleStatus;
use App\Services\Billing\CustomerService;
use App\Services\Inventory\ProductService;
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sales (receipts), their lines and pending items.
 *
 * Frontend-first: the records are sample data. In the backend phase they
 * become the sales and sale_items tables; keep the method names and returned
 * shapes so the views do not change.
 *
 * Rules (docs/CONVENTIONS.md, sections 11 to 13):
 * - Every line stores the unit price and unit cost of the moment of the sale.
 * - When stock is short, the missing quantity is a pending item: the sale is
 *   paid in full, what is on hand is released now and the rest later.
 * - Every credit sale is a receipt in Customers & Billing (same number,
 *   customer, date and amount): see Ledger::receipts().
 * - A sale is never deleted: a cancellation is requested with a reason and
 *   approved or rejected by the owner.
 */
class SaleService
{
    public function __construct(private ProductService $products, private CustomerService $customers) {}

    /**
     * Sales matching the history filters, newest first.
     *
     * @param  array{q?: ?string, type?: ?string, status?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function list(array $filters = []): Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $type = PaymentType::tryFrom($filters['type'] ?? '');
        $status = SaleStatus::tryFrom($filters['status'] ?? '');

        return $this->all()
            ->when($search !== '', fn ($sales) => $sales->filter(
                fn ($s) => str_contains(mb_strtolower($s->number.' '.$s->customer.' '.$s->items->pluck('name')->implode(' ')), $search)
            ))
            ->when($type, fn ($sales) => $sales->where('payment_type', $type))
            ->when($status, fn ($sales) => $sales->where('status', $status))
            ->when($filters['from'] ?? null, fn ($sales, $from) => $sales->filter(fn ($s) => substr($s->date, 0, 10) >= $from))
            ->when($filters['to'] ?? null, fn ($sales, $to) => $sales->filter(fn ($s) => substr($s->date, 0, 10) <= $to))
            ->values();
    }

    /**
     * Totals for the stat cards on the sales history. Cancelled sales do not count.
     *
     * @return array<string, int|float>
     */
    public function summary(): array
    {
        $today = $this->today();
        $all = $this->all();

        return [
            'sales_today' => $today->sum('total'),
            'transactions_today' => $today->count(),
            'cash_today' => $today->where('payment_type', PaymentType::Cash)->sum('total'),
            'credit_today' => $today->where('payment_type', PaymentType::Credit)->sum('total'),
            'pending_sales' => $all->where('status', SaleStatus::PartiallyReleased)->count(),
            'pending_items' => $all->where('status', SaleStatus::PartiallyReleased)->sum('pending_qty'),
            'cancel_requests' => $all->where('status', SaleStatus::CancelRequested)->count(),
        ];
    }

    /**
     * Today's sales that count toward the totals (not cancelled), newest first.
     */
    public function today(): Collection
    {
        return $this->all()
            ->filter(fn ($s) => str_starts_with($s->date, SampleData::TODAY) && $s->status !== SaleStatus::Cancelled)
            ->values();
    }

    /**
     * Latest sales for the dashboard, newest first, in the dashboard's shape.
     */
    public function recent(int $count = 5): Collection
    {
        return $this->all()->take($count)->map(fn ($s) => (object) [
            'id' => $s->id,
            'reference' => $s->number,
            'date' => $s->date,
            'customer' => $s->customer,
            'payment_type' => $s->payment_type,
            'total' => $s->total,
            'status' => $s->status,
        ])->values();
    }

    /**
     * Sales total per day for the last $days days up to today (dashboard chart).
     * Cancelled sales do not count.
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public function dailyTotals(int $days = 7): array
    {
        $sales = $this->all()->where('status', '!==', SaleStatus::Cancelled);
        $labels = $values = [];

        for ($i = $days - 1; $i >= 0; $i--) {
            $day = Carbon::parse(SampleData::TODAY)->subDays($i);
            $labels[] = $day->format('M j');
            $values[] = round($sales->filter(fn ($s) => str_starts_with($s->date, $day->toDateString()))->sum('total'), 2);
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * Most-sold products this month by quantity (dashboard). Cancelled sales
     * do not count; revenue is the line totals at the prices stored on the sale,
     * before any sale discount.
     */
    public function bestSellers(int $count = 5): Collection
    {
        $month = substr(SampleData::TODAY, 0, 7);

        return $this->all()
            ->filter(fn ($s) => str_starts_with($s->date, $month) && $s->status !== SaleStatus::Cancelled)
            ->flatMap(fn ($s) => $s->items)
            ->groupBy('product_id')
            ->map(fn ($lines) => (object) [
                'product_id' => $lines->first()->product_id,
                'product' => $lines->first()->name,
                'quantity' => $lines->sum('quantity'),
                'revenue' => round($lines->sum('total'), 2),
            ])
            ->sortByDesc(fn ($p) => [$p->quantity, $p->revenue])
            ->take($count)
            ->values();
    }

    public function find(int $id): ?object
    {
        return $this->all()->firstWhere('id', $id);
    }

    /**
     * A sale by its receipt number ("SR-0159", "sr-159" or "159"), or null.
     */
    public function findByNumber(?string $number): ?object
    {
        $digits = (int) preg_replace('/\D/', '', (string) $number);

        return $digits ? $this->find($digits) : null;
    }

    /**
     * Number the next sale will get.
     */
    public function nextNumber(): string
    {
        return self::number($this->all()->max('id') + 1);
    }

    public static function number(int $id): string
    {
        return 'SR-'.str_pad((string) $id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Products the cashier can sell, with today's price and stock on hand.
     */
    public function catalog(): Collection
    {
        return $this->products->list()->map(fn ($p) => (object) [
            'id' => $p->id,
            'sku' => $p->sku,
            'name' => $p->name,
            'brand' => $p->brand,
            'category' => $p->category,
            'unit' => $p->unit,
            'price' => $p->price,
            'stock' => $p->stock,
            'status' => $p->status,
        ]);
    }

    /**
     * Trusted customers for the sale screen, with what decides if they can
     * buy on credit: credit hold, credit limit and available credit.
     */
    public function creditCustomers(): Collection
    {
        return $this->customers->list()->map(fn ($c) => (object) [
            'id' => $c->id,
            'name' => $c->name,
            'credit_hold' => $c->credit_hold,
            'credit_limit' => $c->credit_limit,
            'balance' => $c->balance,
            'overdue' => $c->overdue,
            'available_credit' => $c->available_credit,
            'advance' => $c->advance,
        ]);
    }

    /**
     * Every sale, newest first, with its lines, totals, pending items, status
     * and history worked out.
     */
    private function all(): Collection
    {
        $products = $this->products->list()->keyBy('id');

        return SampleData::collect($this->rows())
            ->each(fn ($sale) => $this->complete($sale, $products))
            ->sortByDesc('date')
            ->values();
    }

    private function complete(object $sale, Collection $products): void
    {
        $sale->number = self::number($sale->id);
        $sale->customer = $sale->customer_id ? $this->customers->options()[$sale->customer_id] : 'Walk-in';

        $sale->items = $sale->items->map(function ($line) use ($products, $sale) {
            $product = $products[$line->product_id];
            $line->sku = $product->sku;
            $line->name = $product->name;
            $line->unit = $product->unit;
            // Cost at the time of the sale: costs went up 5% with delivery DR-0031 on Dec 6.
            $line->unit_cost = $sale->date >= '2026-12-06 11:30' ? $product->cost : round($product->cost * 0.95);
            $line->released ??= $line->quantity;
            $line->pending = $line->quantity - $line->released;
            $line->total = round($line->quantity * $line->unit_price, 2);
            $line->stock = $product->stock;
            $line->releasable = min($line->pending, max($product->stock, 0));

            return $line;
        });

        $sale->subtotal = $sale->items->sum('total');
        $sale->discount ??= 0.0;
        $sale->total = round($sale->subtotal - $sale->discount, 2);
        $sale->change = $sale->payment_type === PaymentType::Cash ? round(($sale->tendered ?? $sale->total) - $sale->total, 2) : null;
        $sale->item_count = $sale->items->sum('quantity');
        $sale->pending_qty = $sale->items->sum('pending');
        $sale->cost = $sale->items->sum(fn ($l) => $l->quantity * $l->unit_cost); // owner only
        $sale->profit = round($sale->total - $sale->cost, 2); // owner only

        $cancel = $sale->cancellation ?? null;
        $sale->cancellation = $cancel;
        $sale->status = match (true) {
            $cancel && $cancel->decided_at && $cancel->approved => SaleStatus::Cancelled,
            $cancel && ! $cancel->decided_at => SaleStatus::CancelRequested,
            $sale->pending_qty > 0 => SaleStatus::PartiallyReleased,
            default => SaleStatus::Completed,
        };

        $sale->history = $this->history($sale);
    }

    /**
     * What happened to a sale, oldest first (from the audit trail in phase 2).
     */
    private function history(object $sale): Collection
    {
        $entries = [['at' => $sale->date, 'by' => $sale->cashier, 'icon' => 'receipt', 'text' => ucfirst($sale->payment_type->value).' sale recorded']];

        if ($sale->discount > 0) {
            $entries[] = ['at' => $sale->date, 'by' => $sale->discount_approved_by, 'icon' => 'percent',
                'text' => 'Discount of ₱'.number_format($sale->discount, 2).' approved: '.$sale->discount_reason];
        }
        if ($sale->pending_qty > 0) {
            $entries[] = ['at' => $sale->date, 'by' => $sale->cashier, 'icon' => 'hourglass-split',
                'text' => $sale->pending_qty.' '.($sale->pending_qty === 1 ? 'item' : 'items').' pending: not enough stock'];
        }
        if ($cancel = $sale->cancellation) {
            $entries[] = ['at' => $cancel->requested_at, 'by' => $cancel->requested_by, 'icon' => 'x-circle', 'text' => 'Cancellation requested: '.$cancel->reason];
            if ($cancel->decided_at) {
                $entries[] = ['at' => $cancel->decided_at, 'by' => $cancel->decided_by, 'icon' => $cancel->approved ? 'check2-circle' : 'arrow-counterclockwise',
                    'text' => $cancel->approved ? 'Cancellation approved' : 'Cancellation rejected: '.$cancel->decision_reason];
            }
        }

        return SampleData::collect($entries);
    }

    /**
     * Sample sales. Prices are the ones stored on each line when it was sold,
     * so older sales show older prices. Credit sales match Ledger's receipts.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        $cash = PaymentType::Cash;
        $credit = PaymentType::Credit;
        $line = fn (int $product, int $quantity, float $price, ?int $released = null) => ['product_id' => $product, 'quantity' => $quantity, 'unit_price' => $price, 'released' => $released];

        return [
            // Credit sales (also receipts in Customers & Billing).
            ['id' => 50, 'date' => '2026-08-10 10:15', 'customer_id' => 2, 'payment_type' => $credit, 'cashier' => 'Maricel Dela Cruz', 'items' => [$line(4, 2, 1200)]],
            ['id' => 71, 'date' => '2026-09-01 09:40', 'customer_id' => 2, 'payment_type' => $credit, 'cashier' => 'Joel Bautista', 'items' => [$line(1, 6, 275)]],
            ['id' => 98, 'date' => '2026-10-02 14:20', 'customer_id' => 2, 'payment_type' => $credit, 'cashier' => 'Maricel Dela Cruz', 'items' => [$line(4, 5, 1200), $line(7, 1, 500)]],
            ['id' => 102, 'date' => '2026-10-15 11:05', 'customer_id' => 1, 'payment_type' => $credit, 'cashier' => 'Liza Mendoza', 'items' => [$line(1, 12, 285), $line(3, 9, 220)],
                'discount' => 200.00, 'discount_reason' => 'Fleet order', 'discount_approved_by' => 'Store Owner'],
            ['id' => 118, 'date' => '2026-10-25 16:30', 'customer_id' => 2, 'payment_type' => $credit, 'cashier' => 'Liza Mendoza',
                'items' => [$line(5, 3, 3875), $line(4, 1, 1250), $line(9, 1, 725), $line(2, 2, 300)]],
            ['id' => 110, 'date' => '2026-11-05 10:00', 'customer_id' => 4, 'payment_type' => $credit, 'cashier' => 'Maricel Dela Cruz', 'items' => [$line(7, 5, 520), $line(10, 2, 200)]],
            ['id' => 121, 'date' => '2026-11-12 13:45', 'customer_id' => 1, 'payment_type' => $credit, 'cashier' => 'Joel Bautista', 'items' => [$line(4, 8, 1250)],
                'discount' => 200.00, 'discount_reason' => 'Fleet order', 'discount_approved_by' => 'Store Owner'],
            ['id' => 125, 'date' => '2026-11-20 15:10', 'customer_id' => 3, 'payment_type' => $credit, 'cashier' => 'Joel Bautista', 'items' => [$line(1, 12, 285), $line(9, 4, 725), $line(7, 3, 520)]],
            ['id' => 130, 'date' => '2026-11-28 09:30', 'customer_id' => 1, 'payment_type' => $credit, 'cashier' => 'Maricel Dela Cruz', 'items' => [$line(2, 18, 300), $line(3, 5, 220)]],

            // December. Prices went up 5% with delivery DR-0031 on Dec 6 at 11:30,
            // so sales before then show the older prices.
            ['id' => 135, 'date' => '2026-12-01 08:40', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Joel Bautista', 'tendered' => 1500.00, 'items' => [$line(1, 4, 285), $line(3, 1, 220)]],
            ['id' => 136, 'date' => '2026-12-01 10:20', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 1500.00, 'items' => [$line(9, 1, 725), $line(1, 2, 285)]],
            ['id' => 137, 'date' => '2026-12-01 13:15', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Paolo Garcia', 'tendered' => 2000.00, 'items' => [$line(9, 2, 725), $line(10, 2, 200)]],
            ['id' => 138, 'date' => '2026-12-01 15:30', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Joel Bautista', 'tendered' => 2500.00, 'items' => [$line(2, 4, 300), $line(1, 4, 285)]],
            ['id' => 139, 'date' => '2026-12-01 16:50', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 3000.00, 'items' => [$line(7, 4, 520), $line(6, 2, 360)]],
            ['id' => 140, 'date' => '2026-12-02 09:05', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Joel Bautista', 'tendered' => 2100.00, 'items' => [$line(7, 4, 520)]],
            ['id' => 141, 'date' => '2026-12-02 10:40', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 3000.00, 'items' => [$line(4, 2, 1250), $line(3, 2, 220)]],
            ['id' => 142, 'date' => '2026-12-02 14:10', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Paolo Garcia', 'tendered' => 2000.00, 'items' => [$line(1, 6, 285), $line(3, 1, 220)]],
            ['id' => 143, 'date' => '2026-12-02 16:25', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 1200.00, 'items' => [$line(10, 4, 200), $line(6, 1, 360)]],
            ['id' => 144, 'date' => '2026-12-03 09:30', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Paolo Garcia', 'tendered' => 1500.00, 'items' => [$line(9, 1, 725), $line(2, 2, 300)]],
            ['id' => 145, 'date' => '2026-12-03 11:20', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Joel Bautista', 'tendered' => 5000.00, 'items' => [$line(4, 4, 1250)]],
            ['id' => 146, 'date' => '2026-12-03 14:30', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 1000.00, 'items' => [$line(6, 2, 360)],
                'cancellation' => ['requested_by' => 'Maricel Dela Cruz', 'requested_at' => '2026-12-06 16:05', 'reason' => 'Customer brought one air filter back.',
                    'decided_by' => 'Store Owner', 'decided_at' => '2026-12-06 16:12', 'approved' => false,
                    'decision_reason' => 'Sale was correct. Process it as a return instead.']],
            ['id' => 147, 'date' => '2026-12-03 16:00', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 3000.00, 'items' => [$line(1, 8, 285), $line(3, 2, 220)]],
            ['id' => 148, 'date' => '2026-12-04 08:55', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Joel Bautista', 'tendered' => 4200.00, 'items' => [$line(7, 8, 520)]],
            ['id' => 149, 'date' => '2026-12-04 11:10', 'customer_id' => 5, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 2080.00, 'items' => [$line(2, 4, 300), $line(3, 4, 220)]],
            ['id' => 150, 'date' => '2026-12-04 13:40', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Paolo Garcia', 'tendered' => 1200.00, 'items' => [$line(6, 2, 360), $line(10, 2, 200)]],
            ['id' => 151, 'date' => '2026-12-04 15:15', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Joel Bautista', 'tendered' => 2000.00, 'items' => [$line(1, 4, 285), $line(2, 2, 300)]],
            ['id' => 152, 'date' => '2026-12-05 08:20', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Joel Bautista', 'tendered' => 345.00, 'items' => [$line(8, 1, 345)],
                'cancellation' => ['requested_by' => 'Joel Bautista', 'requested_at' => '2026-12-05 08:22', 'reason' => 'Customer left without paying.',
                    'decided_by' => 'Store Owner', 'decided_at' => '2026-12-05 08:25', 'approved' => true, 'decision_reason' => null]],
            ['id' => 153, 'date' => '2026-12-05 09:35', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 3000.00, 'items' => [$line(9, 3, 725), $line(1, 2, 285)]],
            ['id' => 154, 'date' => '2026-12-05 10:45', 'customer_id' => 4, 'payment_type' => $cash, 'cashier' => 'Joel Bautista', 'tendered' => 5000.00, 'items' => [$line(4, 4, 1250, 2)]],
            ['id' => 155, 'date' => '2026-12-05 13:30', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Paolo Garcia', 'tendered' => 1020.00, 'items' => [$line(3, 3, 220), $line(6, 1, 360)]],
            ['id' => 156, 'date' => '2026-12-05 16:10', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 3000.00, 'items' => [$line(2, 6, 300), $line(7, 2, 520)]],
            ['id' => 157, 'date' => '2026-12-06 09:15', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 1600.00, 'items' => [$line(1, 4, 285), $line(3, 2, 220)]],
            ['id' => 158, 'date' => '2026-12-06 10:50', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 3000.00, 'items' => [$line(4, 2, 1250), $line(10, 2, 200)]],
            ['id' => 159, 'date' => '2026-12-06 13:05', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Paolo Garcia', 'tendered' => 1200.00, 'items' => [$line(1, 4, 300)]],
            ['id' => 160, 'date' => '2026-12-06 14:20', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Paolo Garcia', 'tendered' => 2000.00, 'items' => [$line(9, 2, 765), $line(6, 1, 375)]],
            ['id' => 161, 'date' => '2026-12-06 15:40', 'customer_id' => 2, 'payment_type' => $cash, 'cashier' => 'Paolo Garcia', 'tendered' => 4300.00, 'items' => [$line(5, 1, 4080), $line(10, 1, 210)]],

            // Today (SampleData::TODAY): ₱6,590.00 in 6 sales, as on the dashboard.
            ['id' => 162, 'date' => '2026-12-07 09:12', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 700.00, 'items' => [$line(2, 2, 320)]],
            ['id' => 163, 'date' => '2026-12-07 09:58', 'customer_id' => 3, 'payment_type' => $credit, 'cashier' => 'Maricel Dela Cruz', 'items' => [$line(9, 1, 765)],
                'discount' => 5.00, 'discount_reason' => 'Rounded down to ₱760', 'discount_approved_by' => 'Store Owner'],
            ['id' => 164, 'date' => '2026-12-07 10:30', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 1000.00, 'items' => [$line(7, 1, 545), $line(10, 1, 210)]],
            ['id' => 165, 'date' => '2026-12-07 11:47', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 500.00, 'items' => [$line(10, 2, 210)],
                'cancellation' => ['requested_by' => 'Maricel Dela Cruz', 'requested_at' => '2026-12-07 12:05', 'reason' => 'Customer changed their mind before leaving the counter.',
                    'decided_by' => null, 'decided_at' => null, 'approved' => null, 'decision_reason' => null]],
            ['id' => 166, 'date' => '2026-12-07 14:05', 'customer_id' => 1, 'payment_type' => $credit, 'cashier' => 'Maricel Dela Cruz', 'items' => [$line(6, 4, 375), $line(1, 4, 300)]],
            ['id' => 167, 'date' => '2026-12-07 15:20', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 1500.00,
                'items' => [$line(8, 2, 365, 0), $line(6, 1, 375), $line(10, 1, 210)]],
        ];
    }

    /**
     * Days since the sale, for the return period check.
     */
    public static function daysSince(object $sale): int
    {
        return (int) Carbon::parse(substr($sale->date, 0, 10))->diffInDays(Carbon::parse(SampleData::TODAY));
    }
}
