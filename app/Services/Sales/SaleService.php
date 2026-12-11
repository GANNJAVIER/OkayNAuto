<?php

namespace App\Services\Sales;

use App\Enums\PaymentType;
use App\Enums\SaleStatus;
use App\Services\Billing\CustomerService;
use App\Services\Inventory\ProductService;
use App\Support\DocumentNumber;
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
 * - The stored sales are in SaleRecords; every credit sale there is also a
 *   receipt in Customers & Billing (Ledger reads SaleRecords::creditSales()).
 * - A sale is never deleted: a cancellation is requested with a reason and
 *   approved or rejected by the owner.
 */
class SaleService
{
    public function __construct(
        private ProductService $products,
        private CustomerService $customers,
        private SaleRecords $records,
    ) {}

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
        return DocumentNumber::make('SR', $id);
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

        return SampleData::collect($this->records->rows())
            ->each(fn ($sale) => $this->complete($sale, $products))
            ->sortByDesc('date')
            ->values();
    }

    private function complete(object $sale, Collection $products): void
    {
        $sale->number = self::number($sale->id);
        $sale->customer = $sale->customer_id ? $this->customers->options()[$sale->customer_id] : 'Walk-in';

        $sale->items = $sale->items->map(function ($line) use ($products) {
            $product = $products[$line->product_id];
            $line->sku = $product->sku;
            $line->name = $product->name;
            $line->unit = $product->unit;
            // unit_cost is stored on the line (SaleRecords), like unit_price: never today's cost.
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
     * Days since the sale, for the return period check.
     */
    public static function daysSince(object $sale): int
    {
        return (int) Carbon::parse(substr($sale->date, 0, 10))->diffInDays(Carbon::parse(SampleData::TODAY));
    }
}
