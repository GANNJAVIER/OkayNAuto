<?php

namespace App\Services\Sales;

use App\Enums\AuditEvent;
use App\Enums\MovementType;
use App\Enums\PaymentType;
use App\Enums\SaleStatus;
use App\Services\Admin\AuditLogService;
use App\Services\Billing\CustomerService;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockLedger;
use App\Support\DocumentNumber;
use App\Support\Format;
use App\Support\SampleData;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sales (receipts), their lines and pending items.
 *
 * The records are the sales, sale_items and sale_releases tables (phase 3),
 * read through SaleRecords. Sales, releases and cancellations save here, move
 * stock through StockLedger and write the audit trail.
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
        private AuditLogService $audit,
    ) {}

    /**
     * Sales matching the history filters, newest first. Every match: for a
     * screen, use page(), which loads only the sales it shows.
     *
     * @param  array{q?: ?string, type?: ?string, status?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function list(array $filters = []): Collection
    {
        return $this->load($this->searchIds($filters));
    }

    /**
     * One page of the Sales History: the database finds the page's sales
     * (search_sales()) and the totals row of every page (search_sales_totals()),
     * so only the sales shown are loaded.
     *
     * @param  array{q?: ?string, type?: ?string, status?: ?string, from?: ?string, to?: ?string}  $filters
     * @return array{0: LengthAwarePaginator, 1: object} the page, and totals: counted (not cancelled), items, total
     */
    public function page(array $filters, int $perPage): array
    {
        $totals = DB::selectOne('SELECT * FROM search_sales_totals(?, ?, ?, ?::date, ?::date)', $this->searchArgs($filters));
        // A page past the end shows the last page (as Pages::of()).
        $page = min(max(1, (int) request()->query('page', 1)), max(1, (int) ceil($totals->matches / $perPage)));
        $sales = (int) $totals->matches === 0 ? collect() : $this->load($this->searchIds($filters, $perPage, ($page - 1) * $perPage));

        $paginator = (new LengthAwarePaginator($sales, (int) $totals->matches, $perPage, $page, ['path' => request()->url()]))->withQueryString();

        return [$paginator, (object) [
            'counted' => (int) $totals->counted, 'items' => (int) $totals->items, 'total' => round((float) $totals->total, 2),
        ]];
    }

    /**
     * Totals for the stat cards on the sales history. Cancelled sales do not count.
     *
     * @return array<string, int|float>
     */
    public function summary(): array
    {
        $types = collect(DB::select('SELECT * FROM sales_by_payment_type(?::date, ?::date)', [SampleData::TODAY, SampleData::TODAY]))
            ->keyBy('payment_type');
        $waiting = DB::selectOne('SELECT * FROM pending_and_cancellations()');
        $amount = fn (PaymentType $type) => round((float) ($types[$type->value]->amount ?? 0), 2);

        return [
            'sales_today' => round($amount(PaymentType::Cash) + $amount(PaymentType::Credit), 2),
            'transactions_today' => (int) $types->sum('sales'),
            'cash_today' => $amount(PaymentType::Cash),
            'credit_today' => $amount(PaymentType::Credit),
            'pending_sales' => (int) $waiting->pending_sales,
            'pending_items' => (int) $waiting->pending_items,
            'cancel_requests' => (int) $waiting->cancel_requests,
        ];
    }

    /**
     * Today's sales that count toward the totals (not cancelled), newest first.
     */
    public function today(): Collection
    {
        return $this->list(['from' => SampleData::TODAY, 'to' => SampleData::TODAY])
            ->where('status', '!==', SaleStatus::Cancelled)
            ->values();
    }

    /**
     * Latest sales for the dashboard, newest first, in the dashboard's shape.
     */
    public function recent(int $count = 5): Collection
    {
        return $this->load($this->searchIds([], $count))->map(fn ($s) => (object) [
            'id' => $s->id,
            'reference' => $s->number,
            'date' => $s->date,
            'customer' => $s->customer,
            'payment_type' => $s->payment_type,
            'total' => $s->total,
            'status' => $s->status,
        ])->values();
    }

    public function find(int $id): ?object
    {
        return $this->load([$id])->first();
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
        return DocumentNumber::peek('SR');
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
     * buy on credit: only the credit hold. There is no credit limit (client
     * decision); walk-in customers are not listed and always pay in full.
     */
    public function creditCustomers(): Collection
    {
        return $this->customers->list()->map(fn ($c) => (object) [
            'id' => $c->id,
            'name' => $c->name,
            // On hold and no exception from the owner: no credit sale.
            'credit_hold' => $c->credit_hold && ! $c->credit_exception,
            'credit_exception' => $c->credit_exception,
            'balance' => $c->balance,
            'overdue' => $c->overdue,
            'advance' => $c->advance,
        ]);
    }

    /**
     * Records a sale from the point of sale. The product rows are locked
     * (SELECT … FOR UPDATE) and the price, cost and stock read under the lock,
     * so two cashiers selling the last item wait for each other: the first
     * gets it, the second sale goes through with it pending (never below zero).
     * A credit sale needs a trusted customer not on credit hold, or one the
     * owner allowed an exception for (used up here).
     *
     * @param  array{payment_type: string, customer_id?: ?int, items: array<int, array{product_id: int, quantity: int}>, discount?: ?float, discount_reason?: ?string, tendered?: ?float}  $data
     */
    public function create(array $data): object
    {
        $user = auth()->user();
        $credit = $data['payment_type'] === PaymentType::Credit->value;

        $id = DB::transaction(function () use ($data, $user, $credit) {
            $customer = null;
            if (! empty($data['customer_id'])) {
                DB::table('customers')->where('id', $data['customer_id'])->lockForUpdate()->first()
                    ?? throw ValidationException::withMessages(['customer_id' => 'Choose a customer from the list.']);
                $this->customers->refresh();
                $customer = $this->customers->list()->firstWhere('id', (int) $data['customer_id']);
            }
            if ($credit && $customer->credit_hold && ! $customer->credit_exception) {
                throw ValidationException::withMessages(['customer_id' => self::holdMessage($customer)]);
            }

            $wanted = collect($data['items'])->map(fn ($i) => ['product_id' => (int) $i['product_id'], 'quantity' => (int) $i['quantity']])->values();
            $stock = StockLedger::lock($wanted->pluck('product_id')->all());
            $products = DB::table('products')->whereIn('id', array_keys($stock))->get()->keyBy('id');
            $lines = $wanted->map(fn ($i) => $i + [
                'unit_price' => ProductService::priceFor((float) $products[$i['product_id']]->cost, (int) $products[$i['product_id']]->markup),
                'unit_cost' => (float) $products[$i['product_id']]->cost,
                'released' => min($i['quantity'], max($stock[$i['product_id']], 0)),
            ]);

            $subtotal = round($lines->sum(fn ($l) => $l['quantity'] * $l['unit_price']), 2);
            $discount = round((float) ($data['discount'] ?? 0), 2);
            $total = round($subtotal - $discount, 2);
            if ($discount > 0 && $discount >= $subtotal) {
                throw ValidationException::withMessages(['discount' => 'The discount must be less than the subtotal of '.Format::money($subtotal).'.']);
            }
            if (! $credit && (float) $data['tendered'] < $total) {
                throw ValidationException::withMessages(['tendered' => 'The amount received is less than the total of '.Format::money($total).'.']);
            }

            $number = DocumentNumber::next('SR');
            $id = DocumentNumber::id($number);
            DB::table('sales')->insert([
                'id' => $id, 'sold_at' => now(), 'customer_id' => $customer?->id, 'payment_type' => $data['payment_type'],
                'cashier_id' => $user->id, 'tendered' => $credit ? null : round((float) $data['tendered'], 2),
                'discount' => $discount, 'discount_reason' => $discount > 0 ? trim((string) $data['discount_reason']) : null,
                // A cashier's discount is approved by the owner at the counter (ticked on the form): no approver id then.
                'discount_approved_by' => $discount > 0 && ! $user->needsApproval('sales_discount') ? $user->id : null,
            ]);
            DB::table('sale_items')->insert($lines->map(fn ($l) => ['sale_id' => $id] + $l)->all());

            foreach ($lines as $l) {
                if ($l['released'] > 0) {
                    $pending = $l['quantity'] - $l['released'];
                    StockLedger::post($l['product_id'], MovementType::StockOut, 'Sale', $number, -$l['released'],
                        $pending ? "{$pending} pending: not enough stock" : null, $l['unit_cost']);
                }
            }

            $usedException = $credit && $customer->credit_hold;
            if ($usedException) {
                DB::table('customers')->where('id', $customer->id)->update(['credit_exception_at' => null, 'credit_exception_by' => null, 'updated_at' => now()]);
            }

            $pending = $lines->sum(fn ($l) => $l['quantity'] - $l['released']);
            $pendingNames = $lines->filter(fn ($l) => $l['released'] < $l['quantity'])
                ->map(fn ($l) => ($l['quantity'] - $l['released']).' '.$products[$l['product_id']]->name)->implode(', ');
            $this->audit->record('Sales', AuditEvent::Created, ($credit ? 'Credit sale' : 'Cash sale').($pending ? ' with pending items' : ''), $number,
                ($credit ? Format::money($total)." charged to {$customer->name}." : Format::money($total).($customer ? " from {$customer->name}." : '.'))
                .($pending ? " {$pendingNames} pending until stock arrives." : '')
                .($usedException ? ' Credit-hold exception used ('.Format::money($customer->overdue).' overdue).' : ''));
            if ($discount > 0) {
                $approved = ! $user->needsApproval('sales_discount');
                $this->audit->record('Sales', $approved ? AuditEvent::Approved : AuditEvent::Created, $approved ? 'Approved discount' : 'Discount given', $number,
                    Format::money($discount).' off a '.Format::money($subtotal).' '.($credit ? 'credit' : 'cash').' sale'.($customer ? " to {$customer->name}" : '')
                    ." ({$user->name}).".($approved ? '' : ' The owner approved it at the counter.'), [], trim((string) $data['discount_reason']));
            }

            return $id;
        });
        $this->refresh();

        return $this->find($id);
    }

    /**
     * Hands over pending items now that stock has arrived: never more than is
     * pending, and never more than is in stock (read under the product lock).
     *
     * @param  array<int, int|string|null>  $quantities  product id => how many to hand over now
     * @return int how many items were released
     */
    public function release(int $saleId, array $quantities): int
    {
        $count = DB::transaction(function () use ($saleId, $quantities) {
            $this->lockSale($saleId);
            $sale = $this->find($saleId);
            if ($sale->status !== SaleStatus::PartiallyReleased) {
                throw ValidationException::withMessages(['release' => "{$sale->number} has no pending items."]);
            }

            $lines = $sale->items->keyBy('product_id');
            $picked = collect($quantities)->map(fn ($q) => (int) $q)->filter(fn ($q) => $q > 0);
            foreach ($picked as $productId => $quantity) {
                $line = $lines[$productId] ?? throw ValidationException::withMessages(['release' => 'That product is not on this sale.']);
                if ($quantity > $line->pending) {
                    throw ValidationException::withMessages(["release.{$productId}" => "Only {$line->pending} {$line->name} pending."]);
                }
            }

            StockLedger::lock($picked->keys()->all());
            foreach ($picked as $productId => $quantity) {
                $line = $lines[$productId];
                StockLedger::post($productId, MovementType::StockOut, 'Sale', $sale->number, -$quantity, 'Pending item released', (float) $line->unit_cost, "release.{$productId}");
                DB::table('sale_items')->where('sale_id', $sale->id)->where('product_id', $productId)->increment('released', $quantity);
                DB::table('sale_releases')->insert(['sale_id' => $sale->id, 'product_id' => $productId, 'quantity' => $quantity, 'released_at' => now(), 'released_by' => auth()->id()]);
            }

            $left = $sale->pending_qty - $picked->sum();
            $this->audit->record('Sales', AuditEvent::Updated, 'Released pending items', $sale->number,
                $picked->map(fn ($q, $id) => "{$q} {$lines[$id]->name}")->implode(', ').' handed over to '.($sale->customer_id ? $sale->customer : 'the customer').'.'
                .($left ? " {$left} still pending." : ' Nothing is pending now.'));

            return $picked->sum();
        });
        $this->refresh();

        return $count;
    }

    /**
     * Staff ask to cancel a sale, with a reason; it waits for the owner.
     */
    public function requestCancellation(int $saleId, string $reason): object
    {
        DB::transaction(function () use ($saleId, $reason) {
            $this->lockSale($saleId);
            $sale = $this->find($saleId);
            if (! in_array($sale->status, [SaleStatus::Completed, SaleStatus::PartiallyReleased], true)) {
                throw ValidationException::withMessages(['reason' => "{$sale->number} is already {$sale->status->label()}."]);
            }
            if ($sale->cancellation && $sale->cancellation->approved === false) {
                throw ValidationException::withMessages(['reason' => "The owner already rejected cancelling {$sale->number}: {$sale->cancellation->decision_reason} Process a return instead."]);
            }
            if (DB::table('sale_returns')->where('sale_id', $sale->id)->exists()) {
                throw ValidationException::withMessages(['reason' => "Items of {$sale->number} were already returned, so it cannot be cancelled. Return the rest instead."]);
            }

            DB::table('sales')->where('id', $sale->id)->update(['cancel_requested_at' => now(), 'cancel_requested_by' => auth()->id(), 'cancel_reason' => trim($reason)]);
            $this->audit->record('Sales', AuditEvent::Updated, 'Requested sale cancellation', $sale->number,
                Format::money($sale->total)." {$sale->payment_type->value} sale. Waiting for owner approval.", [], trim($reason));
        });
        $this->refresh();

        return $this->find($saleId);
    }

    /**
     * Owner: approves a requested cancellation. Released items go back to stock
     * at the cost they were sold at; a credit sale stops being a receipt.
     */
    public function approveCancellation(int $saleId): object
    {
        DB::transaction(function () use ($saleId) {
            $this->lockSale($saleId);
            $sale = $this->requested($saleId);

            DB::table('sales')->where('id', $sale->id)->update(['cancel_decided_at' => now(), 'cancel_decided_by' => auth()->id(), 'cancel_approved' => true]);
            $released = $sale->items->where('released', '>', 0);
            StockLedger::lock($released->pluck('product_id')->all());
            foreach ($released as $line) {
                StockLedger::post($line->product_id, MovementType::StockIn, 'Sale cancelled', $sale->number, $line->released, 'Cancellation approved', (float) $line->unit_cost);
            }

            $this->audit->record('Sales', AuditEvent::Voided, 'Approved sale cancellation', $sale->number,
                Format::money($sale->total)." {$sale->payment_type->value} sale".($sale->payment_type === PaymentType::Credit ? " to {$sale->customer}" : '')
                .". Requested by {$sale->cancellation->requested_by} at ".Carbon::parse($sale->cancellation->requested_at)->format('g:i A').'.',
                [['field' => 'Status', 'old' => 'Cancellation requested', 'new' => 'Cancelled']], $sale->cancellation->reason);
        });
        $this->refresh();

        return $this->find($saleId);
    }

    /**
     * Owner: rejects a requested cancellation, with a reason. The sale stands.
     */
    public function rejectCancellation(int $saleId, string $reason): object
    {
        DB::transaction(function () use ($saleId, $reason) {
            $this->lockSale($saleId);
            $sale = $this->requested($saleId);

            DB::table('sales')->where('id', $sale->id)->update([
                'cancel_decided_at' => now(), 'cancel_decided_by' => auth()->id(), 'cancel_approved' => false, 'cancel_decision_reason' => trim($reason),
            ]);
            $this->audit->record('Sales', AuditEvent::Rejected, 'Rejected sale cancellation', $sale->number,
                "Requested by {$sale->cancellation->requested_by} at ".Carbon::parse($sale->cancellation->requested_at)->format('g:i A').'.', [], trim($reason));
        });
        $this->refresh();

        return $this->find($saleId);
    }

    /**
     * Why a credit sale is refused for a customer on credit hold.
     */
    public static function holdMessage(object $customer): string
    {
        return "{$customer->name} is on credit hold (".Format::money($customer->overdue).' overdue). Take cash, or ask the owner to allow one credit sale.';
    }

    /**
     * Forget what was read, after a sale is saved.
     */
    public function refresh(): void
    {
        $this->records->refresh();
        $this->products->refresh();
        $this->customers->refresh();
    }

    /**
     * Locks the sale row for this transaction and reads the sale fresh.
     */
    private function lockSale(int $saleId): void
    {
        DB::table('sales')->where('id', $saleId)->lockForUpdate()->first() ?? abort(404, 'Sale not found.');
        $this->refresh();
    }

    private function requested(int $saleId): object
    {
        $sale = $this->find($saleId);
        if ($sale->status !== SaleStatus::CancelRequested) {
            throw ValidationException::withMessages(['reason' => "{$sale->number} has no cancellation waiting for approval."]);
        }

        return $sale;
    }

    /**
     * Ids of the sales matching the history filters, newest first: the stored
     * function search_sales(). No limit: every match.
     *
     * @return array<int, int>
     */
    private function searchIds(array $filters, ?int $limit = null, int $offset = 0): array
    {
        return array_map(fn ($r) => (int) $r->id, DB::select(
            'SELECT id FROM search_sales(?, ?, ?, ?::date, ?::date, ?, ?)',
            [...$this->searchArgs($filters), $limit, $offset],
        ));
    }

    /**
     * The filters as search_sales() takes them: null when not given.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string, 3: ?string, 4: ?string}
     */
    private function searchArgs(array $filters): array
    {
        $date = fn ($value) => is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) && strtotime($value) ? $value : null;
        $search = trim((string) ($filters['q'] ?? ''));

        return [
            $search === '' ? null : $search,
            PaymentType::tryFrom((string) ($filters['type'] ?? ''))?->value,
            SaleStatus::tryFrom((string) ($filters['status'] ?? ''))?->value,
            $date($filters['from'] ?? null),
            $date($filters['to'] ?? null),
        ];
    }

    /**
     * The given sales, in the order given, with their lines, totals, pending
     * items, status and history worked out.
     *
     * @param  array<int, int>  $ids
     */
    private function load(array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }
        $products = $this->products->list()->keyBy('id');
        $customers = $this->customers->options();

        return SampleData::collect($this->records->rows($ids))
            ->each(fn ($sale) => $this->complete($sale, $products, $customers))
            ->values();
    }

    /**
     * @param  array<int, string>  $customers  names by id
     */
    private function complete(object $sale, Collection $products, array $customers): void
    {
        $sale->number = self::number($sale->id);
        $sale->customer = $sale->customer_id ? $customers[$sale->customer_id] : 'Walk-in';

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
     * What happened to a sale, oldest first.
     */
    private function history(object $sale): Collection
    {
        $entries = [['at' => $sale->date, 'by' => $sale->cashier, 'icon' => 'receipt', 'text' => ucfirst($sale->payment_type->value).' sale recorded']];

        if ($sale->discount > 0) {
            $entries[] = ['at' => $sale->date, 'by' => $sale->discount_approved_by, 'icon' => 'percent',
                'text' => 'Discount of ₱'.number_format($sale->discount, 2).' approved: '.$sale->discount_reason];
        }
        // Pending when sold: still pending plus what was handed over since.
        $pending = $sale->pending_qty + $sale->releases->sum('quantity');
        if ($pending > 0) {
            $entries[] = ['at' => $sale->date, 'by' => $sale->cashier, 'icon' => 'hourglass-split',
                'text' => $pending.' '.($pending === 1 ? 'item' : 'items').' pending: not enough stock'];
        }
        foreach ($sale->releases as $release) {
            $name = $sale->items->firstWhere('product_id', $release->product_id)->name;
            $entries[] = ['at' => $release->at, 'by' => $release->by, 'icon' => 'box-arrow-right',
                'text' => "Pending item released: {$release->quantity} {$name}"];
        }
        if ($cancel = $sale->cancellation) {
            $entries[] = ['at' => $cancel->requested_at, 'by' => $cancel->requested_by, 'icon' => 'x-circle', 'text' => 'Cancellation requested: '.$cancel->reason];
            if ($cancel->decided_at) {
                $entries[] = ['at' => $cancel->decided_at, 'by' => $cancel->decided_by, 'icon' => $cancel->approved ? 'check2-circle' : 'arrow-counterclockwise',
                    'text' => $cancel->approved ? 'Cancellation approved' : 'Cancellation rejected: '.$cancel->decision_reason];
            }
        }

        return SampleData::collect($entries)->sortBy('at')->values();
    }

    /**
     * Days since the sale, for the return period check.
     */
    public static function daysSince(object $sale): int
    {
        return (int) Carbon::parse(substr($sale->date, 0, 10))->diffInDays(Carbon::parse(SampleData::TODAY));
    }
}
