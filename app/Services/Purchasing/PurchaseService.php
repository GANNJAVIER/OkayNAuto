<?php

namespace App\Services\Purchasing;

use App\Enums\AuditEvent;
use App\Enums\MovementType;
use App\Enums\PurchaseOrderStatus;
use App\Enums\RejectReason;
use App\Enums\SupplierStatus;
use App\Services\Admin\AuditLogService;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockLedger;
use App\Services\Suppliers\SupplierService;
use App\Support\DocumentNumber;
use App\Support\Format;
use App\Support\Lock;
use App\Support\Procedure;
use App\Support\SampleData;
use App\Support\StoreHours;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchasing: purchase orders and the deliveries received against them.
 *
 * The stored orders and deliveries are in PurchaseRecords (PostgreSQL since
 * backend phase 2); this service works out lines, values and statuses, and
 * saves orders, cancellations and deliveries.
 *
 * Rules (docs/CONVENTIONS.md, section 14):
 * - Products are Inventory's products. Every order and delivery line stores
 *   its own unit cost; a delivery at a new cost changes the product's cost.
 * - Outstanding = ordered − accepted − rejected. Rejected items go back with
 *   the driver: they are not stocked and not paid for.
 * - Every delivery is one supplier invoice in Suppliers: Accounts Payable
 *   reads it from PurchaseRecords::invoices(), so they always agree.
 * - Accepted items are a stock-in in Inventory (source "Delivery"), posted
 *   through StockLedger in the same transaction as the delivery and its invoice.
 */
class PurchaseService
{
    public function __construct(
        private ProductService $products,
        private SupplierService $suppliers,
        private PurchaseRecords $records,
        private AuditLogService $audit,
    ) {}

    /**
     * Purchase orders matching the list filters, newest first.
     *
     * @param  array{q?: ?string, status?: ?string, supplier?: ?string}  $filters
     */
    public function orders(array $filters = []): Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $status = PurchaseOrderStatus::tryFrom($filters['status'] ?? '');

        return $this->allOrders()
            ->when($search !== '', fn ($orders) => $orders->filter(
                fn ($o) => str_contains(mb_strtolower($o->number.' '.$o->supplier.' '.$o->deliveries->pluck('number')->implode(' ').' '.$o->lines->pluck('name')->implode(' ')), $search)
            ))
            ->when($status, fn ($orders) => $orders->where('status', $status))
            ->when($filters['supplier'] ?? null, fn ($orders, $id) => $orders->where('supplier_id', (int) $id))
            ->values();
    }

    public function findOrder(int $id): ?object
    {
        return $this->allOrders()->firstWhere('id', $id);
    }

    /**
     * Totals for the purchase order cards.
     *
     * @return array<string, int|float>
     */
    public function orderSummary(): array
    {
        $orders = $this->allOrders();
        $open = $orders->filter(fn ($o) => $o->status->isOpen());
        $month = substr(SampleData::TODAY, 0, 7);

        return [
            'open' => $open->count(),
            'awaiting' => $open->sum('outstanding_value'),
            'awaiting_items' => $open->sum('outstanding_qty'),
            'partial' => $orders->where('status', PurchaseOrderStatus::PartiallyReceived)->count(),
            'late' => $orders->where('late', true)->count(),
            'received_month' => $this->allDeliveries()->filter(fn ($d) => str_starts_with($d->date, $month))->sum('invoice_total'),
            'deliveries_month' => $this->allDeliveries()->filter(fn ($d) => str_starts_with($d->date, $month))->count(),
        ];
    }

    /**
     * Deliveries (purchase history) matching the filters, newest first.
     *
     * @param  array{q?: ?string, supplier?: ?string, from?: ?string, to?: ?string, rejects?: ?string}  $filters
     */
    public function deliveries(array $filters = []): Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));

        return $this->allDeliveries()
            ->when($search !== '', fn ($rows) => $rows->filter(
                fn ($d) => str_contains(mb_strtolower($d->number.' '.$d->order_number.' '.$d->invoice.' '.$d->supplier.' '.$d->lines->pluck('name')->implode(' ')), $search)
            ))
            ->when($filters['supplier'] ?? null, fn ($rows, $id) => $rows->where('supplier_id', (int) $id))
            ->when($filters['from'] ?? null, fn ($rows, $from) => $rows->filter(fn ($d) => substr($d->date, 0, 10) >= $from))
            ->when($filters['to'] ?? null, fn ($rows, $to) => $rows->filter(fn ($d) => substr($d->date, 0, 10) <= $to))
            ->when($filters['rejects'] ?? null, fn ($rows) => $rows->where('rejected', '>', 0))
            ->values();
    }

    public function findDelivery(int $id): ?object
    {
        return $this->allDeliveries()->firstWhere('id', $id);
    }

    /**
     * Latest deliveries, newest first (dashboard).
     */
    public function recentDeliveries(int $count = 3): Collection
    {
        return $this->allDeliveries()->take($count)->values();
    }

    /**
     * A supplier's orders in the shape of the supplier profile's purchase history.
     */
    public function supplierHistory(?int $supplierId = null): Collection
    {
        return $this->allOrders()
            ->when($supplierId, fn ($orders) => $orders->where('supplier_id', $supplierId))
            ->map(function ($o) {
                $delivered = $o->deliveries->isNotEmpty();
                [$label, $variant] = match (true) {
                    $o->status === PurchaseOrderStatus::Received && $o->rejected_qty > 0 => ['Delivered with rejects', 'danger'],
                    default => [$o->status->label(), $o->status->color()],
                };

                return (object) [
                    'order_id' => $o->id,
                    'po_ref' => $o->number,
                    'delivery_id' => $o->deliveries->last()?->id,
                    'reference' => $delivered ? $o->deliveries->pluck('number')->implode(', ') : null,
                    'supplier_id' => $o->supplier_id,
                    'date' => $delivered ? substr($o->deliveries->last()->date, 0, 10) : $o->date,
                    'items' => $delivered ? $o->accepted_qty + $o->rejected_qty : $o->ordered_qty,
                    'accepted' => $o->accepted_qty,
                    'rejected' => $o->rejected_qty,
                    'amount' => $delivered ? $o->invoiced : $o->ordered_value,
                    'status' => $label,
                    'variant' => $variant,
                ];
            })
            ->values();
    }

    /**
     * Number the next order or delivery will get.
     */
    public function nextOrderNumber(): string
    {
        return DocumentNumber::peek('PO');
    }

    public function nextDeliveryNumber(): string
    {
        return DocumentNumber::peek('DR');
    }

    public static function orderNumber(int $id): string
    {
        return DocumentNumber::make('PO', $id);
    }

    public static function deliveryNumber(int $id): string
    {
        return DocumentNumber::make('DR', $id);
    }

    /**
     * Products that can be ordered, with current cost and stock (Inventory).
     */
    public function catalog(): Collection
    {
        return $this->products->list()->map(fn ($p) => (object) [
            'id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'unit' => $p->unit,
            'cost' => $p->cost, 'stock' => $p->stock, 'low_stock_level' => $p->low_stock_level,
        ])->values();
    }

    /**
     * Suppliers that can receive new orders (inactive ones cannot).
     *
     * @return array<int, string> id => name
     */
    /** Days from ordering to the expected delivery. */
    public const DELIVERY_DAYS = 7;

    /**
     * The expected delivery of an order placed today: one week later.
     */
    public static function expectedDelivery(): Carbon
    {
        return today()->addDays(self::DELIVERY_DAYS);
    }

    public function activeSuppliers(): array
    {
        return $this->suppliers->profiles()
            ->where('status', SupplierStatus::Active)
            ->sortBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Saves a new purchase order (ordered today) and gives its number.
     *
     * @param  array{supplier_id: int|string, expected?: ?string, notes?: ?string, lines: array<int, array{product_id: int|string, quantity: int|string, unit_cost: float|string}>}  $data
     */
    public function createOrder(array $data): object
    {
        $id = DB::transaction(function () use ($data) {
            $number = DocumentNumber::next('PO');
            $id = DocumentNumber::id($number);
            $lines = collect($data['lines'])->map(fn ($l) => [
                'product_id' => (int) $l['product_id'], 'quantity' => (int) $l['quantity'], 'unit_cost' => round((float) $l['unit_cost'], 2),
            ])->values();

            Procedure::call('purchase_order_add', [
                'actor' => auth()->id(), 'id' => $id, 'supplier_id' => (int) $data['supplier_id'], 'expected' => $data['expected'] ?? null,
                'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null, 'lines' => $lines->all(),
            ], 'lines');

            $total = $lines->sum(fn ($l) => $l['quantity'] * $l['unit_cost']);
            $this->audit->record('Purchasing', AuditEvent::Created, 'Created purchase order', $number,
                $this->suppliers->supplierOptions()[(int) $data['supplier_id']].' · '.$lines->sum('quantity').' items', [
                    ['field' => 'Total', 'old' => null, 'new' => Format::money($total)],
                    ['field' => 'Expected', 'old' => null, 'new' => $data['expected'] ?? null],
                ]);

            return $id;
        });
        $this->records->refresh();

        return $this->findOrder($id);
    }

    /**
     * Cancels an order that has not arrived, or closes the rest of one that
     * arrived in part. The order is kept with the reason.
     */
    public function cancelOrder(int $id, string $reason): object
    {
        DB::transaction(function () use ($id, $reason) {
            Lock::row('purchase_orders', $id) ?? abort(404);
            $this->records->refresh();
            $order = $this->findOrder($id);

            if (! $order->status->isOpen()) {
                throw ValidationException::withMessages(['reason' => "{$order->number} is {$order->status->label()}: there is nothing left to cancel."]);
            }

            Procedure::call('purchase_order_cancel', ['actor' => auth()->id(), 'id' => $id, 'reason' => trim($reason)], 'reason');

            $nothingArrived = $order->status === PurchaseOrderStatus::Ordered;
            $this->audit->record('Purchasing', AuditEvent::Voided, $nothingArrived ? 'Cancelled purchase order' : 'Closed rest of purchase order',
                $order->number, $order->supplier, [
                    ['field' => 'Status', 'old' => $order->status->label(), 'new' => ($nothingArrived ? PurchaseOrderStatus::Cancelled : PurchaseOrderStatus::Closed)->label()],
                    ['field' => 'Items not coming', 'old' => null, 'new' => (string) $order->outstanding_qty],
                ], trim($reason));
        });
        $this->records->refresh();

        return $this->findOrder($id);
    }

    /**
     * Receives a delivery against an open order, in one transaction: the
     * accepted items go into stock (Delivery), the supplier's invoice goes into
     * Accounts Payable, and a product delivered at a new cost gets that cost
     * (so the supplier's latest cost and the selling price follow).
     *
     * @param  array{date: string, invoice: string, invoice_total: float|string, adjustment_note?: ?string, notes?: ?string, lines: array<int|string, array{accepted?: ?int, rejected?: ?int, reject_reason?: ?string, unit_cost: float|string}>}  $data
     */
    public function receiveDelivery(int $orderId, array $data): object
    {
        $id = DB::transaction(function () use ($orderId, $data) {
            Lock::row('purchase_orders', $orderId) ?? abort(404);
            $this->records->refresh();
            $order = $this->findOrder($orderId);
            if (! $order->status->isOpen()) {
                throw ValidationException::withMessages(['lines' => "{$order->number} is {$order->status->label()}: it is not waiting for a delivery."]);
            }

            $ordered = $order->lines->keyBy('product_id');
            $lines = collect($data['lines'])
                ->map(fn ($l, $productId) => [
                    'product_id' => (int) $productId, 'accepted' => (int) ($l['accepted'] ?? 0), 'rejected' => (int) ($l['rejected'] ?? 0),
                    'reject_reason' => ((int) ($l['rejected'] ?? 0)) > 0 ? $l['reject_reason'] : null, 'unit_cost' => round((float) $l['unit_cost'], 2),
                ])
                ->filter(fn ($l) => $l['accepted'] + $l['rejected'] > 0)
                ->values();
            foreach ($lines as $l) {
                $line = $ordered[$l['product_id']];
                if ($line->outstanding < $l['accepted'] + $l['rejected']) {
                    throw ValidationException::withMessages(["lines.{$l['product_id']}.accepted" => "Only {$line->outstanding} {$line->unit} still to come for {$line->name}."]);
                }
            }

            $number = DocumentNumber::next('DR');
            $id = DocumentNumber::id($number);
            // The invoice total is as printed, for everything the agent delivered. Rejected items go
            // back with the agent at once, so their value is taken off: the rest is payable.
            $invoiceTotal = round((float) $data['invoice_total'], 2);
            $returned = round($lines->sum(fn ($l) => $l['rejected'] * $l['unit_cost']), 2);
            $payable = round($invoiceTotal - $returned, 2);
            if ($payable < 0) {
                throw ValidationException::withMessages(['invoice_total' => 'The invoice total must include the rejected items ('.Format::money($returned).').']);
            }
            // Received now; a delivery entered for an earlier day is timed within that day's store hours.
            $receivedAt = Carbon::parse($data['date'].' '.now()->format('H:i:s'));
            if ($receivedAt->toDateString() < today()->toDateString()) {
                $receivedAt = StoreHours::clamp($receivedAt);
            }
            Procedure::call('delivery_add', [
                'actor' => auth()->id(), 'id' => $id, 'order_id' => $orderId, 'received_at' => $receivedAt->toDateTimeString(),
                'notes' => filled($data['notes'] ?? null) ? trim($data['notes']) : null, 'lines' => $lines->all(),
                'invoice' => trim($data['invoice']), 'invoice_date' => $data['date'], 'invoice_amount' => $payable,
                'adjustment_note' => filled($data['adjustment_note'] ?? null) ? trim($data['adjustment_note']) : null,
            ], 'lines');

            StockLedger::lock($lines->pluck('product_id')->all());
            $costChanges = [];
            foreach ($lines as $l) {
                $line = $ordered[$l['product_id']];
                if ($l['accepted'] > 0) {
                    $rejected = $l['rejected'] ? "{$l['rejected']} rejected: ".mb_strtolower(RejectReason::from($l['reject_reason'])->label()) : null;
                    StockLedger::post($l['product_id'], MovementType::StockIn, 'Delivery', $number, $l['accepted'], $rejected, $l['unit_cost']);
                    $old = $this->products->changeCost($l['product_id'], $l['unit_cost'], "Delivery {$number} from {$order->supplier}", $id);
                    if (abs($old - $l['unit_cost']) >= 0.005) {
                        $costChanges[] = ['field' => "Cost of {$line->name}", 'old' => Format::money($old), 'new' => Format::money($l['unit_cost'])];
                    }
                }
            }

            $this->audit->record('Purchasing', AuditEvent::Created, 'Received delivery', $number,
                "{$order->number} from {$order->supplier}, invoice ".trim($data['invoice']), [
                    ['field' => 'Accepted', 'old' => null, 'new' => (string) $lines->sum('accepted')],
                    ['field' => 'Rejected', 'old' => null, 'new' => (string) $lines->sum('rejected')],
                    ['field' => 'Invoice total', 'old' => null, 'new' => Format::money($invoiceTotal)],
                    ...($returned > 0 ? [['field' => 'Rejected, returned to the agent', 'old' => null, 'new' => '− '.Format::money($returned)]] : []),
                    ['field' => 'Payable', 'old' => null, 'new' => Format::money($payable)],
                    ...$costChanges,
                ], $data['adjustment_note'] ?? null);

            return $id;
        });
        $this->records->refresh();
        $this->products->refresh();
        $this->suppliers->refresh();

        return $this->findDelivery($id);
    }

    /**
     * Every order, newest first, with lines, deliveries, quantities and status.
     */
    private function allOrders(): Collection
    {
        $products = $this->products->list()->keyBy('id');
        $suppliers = $this->suppliers->profiles()->keyBy('id');
        $deliveries = $this->allDeliveries()->groupBy('order_id');

        return SampleData::collect($this->records->orderRows())
            ->each(function ($order) use ($products, $suppliers, $deliveries) {
                $supplier = $suppliers[$order->supplier_id];
                $order->number = self::orderNumber($order->id);
                $order->supplier = $supplier->name;
                $order->payment_term = $supplier->payment_term;
                $order->deliveries = ($deliveries[$order->id] ?? collect())->sortBy('date')->values();
                $order->cancellation ??= null;

                $received = $order->deliveries->flatMap(fn ($d) => $d->lines)->groupBy('product_id');
                $stopped = $order->cancellation !== null;

                $order->lines = $order->lines->map(function ($line) use ($products, $received, $stopped) {
                    $product = $products[$line->product_id];
                    $line->sku = $product->sku;
                    $line->name = $product->name;
                    $line->unit = $product->unit;
                    $line->conversions = $product->conversions;
                    $line->total = round($line->quantity * $line->unit_cost, 2);
                    $line->accepted = (int) ($received[$line->product_id] ?? collect())->sum('accepted');
                    $line->rejected = (int) ($received[$line->product_id] ?? collect())->sum('rejected');
                    $left = max(0, $line->quantity - $line->accepted - $line->rejected);
                    $line->outstanding = $stopped ? 0 : $left;
                    $line->cancelled = $stopped ? $left : 0;

                    return $line;
                });

                $order->ordered_qty = $order->lines->sum('quantity');
                $order->ordered_value = round($order->lines->sum('total'), 2);
                $order->accepted_qty = $order->lines->sum('accepted');
                $order->rejected_qty = $order->lines->sum('rejected');
                $order->outstanding_qty = $order->lines->sum('outstanding');
                $order->outstanding_value = round($order->lines->sum(fn ($l) => $l->outstanding * $l->unit_cost), 2);
                $order->cancelled_qty = $order->lines->sum('cancelled');
                $order->invoiced = round($order->deliveries->sum('invoice_total'), 2);

                $order->status = match (true) {
                    $stopped && $order->deliveries->isEmpty() => PurchaseOrderStatus::Cancelled,
                    $stopped => PurchaseOrderStatus::Closed,
                    $order->outstanding_qty === 0 => PurchaseOrderStatus::Received,
                    $order->deliveries->isNotEmpty() => PurchaseOrderStatus::PartiallyReceived,
                    default => PurchaseOrderStatus::Ordered,
                };

                $order->late = $order->status->isOpen() && $order->expected < SampleData::TODAY;
                $order->history = $this->orderHistory($order);
            })
            ->sortByDesc('id')
            ->values();
    }

    private function orderHistory(object $order): Collection
    {
        $entries = [['at' => $order->ordered_at, 'by' => $order->ordered_by, 'icon' => 'cart-plus',
            'text' => 'Ordered '.$order->ordered_qty.' items from '.$order->supplier]];

        foreach ($order->deliveries as $d) {
            $entries[] = ['at' => $d->date, 'by' => $d->received_by, 'icon' => 'truck',
                'text' => "Delivery {$d->number}: {$d->accepted} accepted".($d->rejected ? ", {$d->rejected} rejected" : '')];
        }
        if ($c = $order->cancellation) {
            $entries[] = ['at' => $c->at, 'by' => $c->by, 'icon' => 'x-circle',
                'text' => ($order->deliveries->isEmpty() ? 'Order cancelled: ' : 'Rest of the order closed: ').$c->reason];
        }

        return SampleData::collect($entries)->sortBy('at')->values();
    }

    /**
     * Every delivery, newest first, with lines, values and its payable.
     */
    private function allDeliveries(): Collection
    {
        $products = $this->products->list()->keyBy('id');
        $suppliers = $this->suppliers->supplierOptions();
        $orders = collect($this->records->orderRows())->keyBy('id');
        $payables = $this->suppliers->payables()->keyBy('delivery_ref');

        return SampleData::collect($this->records->deliveryRows())
            ->each(function ($d) use ($products, $suppliers, $orders, $payables) {
                $order = $orders[$d->order_id];
                $ordered = collect($order['lines'])->keyBy('product_id');

                $d->number = self::deliveryNumber($d->id);
                $d->order_number = self::orderNumber($d->order_id);
                $d->supplier_id = $order['supplier_id'];
                $d->supplier = $suppliers[$order['supplier_id']];

                $d->lines = $d->lines->map(function ($line) use ($products, $ordered) {
                    $product = $products[$line->product_id];
                    $line->sku = $product->sku;
                    $line->name = $product->name;
                    $line->unit = $product->unit;
                    $line->conversions = $product->conversions;
                    $line->rejected ??= 0;
                    $line->reject_reason = isset($line->reject_reason) ? RejectReason::from($line->reject_reason) : null;
                    $line->received = $line->accepted + $line->rejected;
                    $line->total = round($line->accepted * $line->unit_cost, 2);
                    $line->ordered_cost = $ordered[$line->product_id]['unit_cost'];
                    $line->cost_changed = abs($line->unit_cost - $line->ordered_cost) > 0.001;

                    return $line;
                });

                $d->accepted = $d->lines->sum('accepted');
                $d->rejected = $d->lines->sum('rejected');
                $d->goods_value = round($d->lines->sum('total'), 2);
                // invoice_total is what is payable: the printed invoice less the rejected items,
                // which went back with the agent (receiveDelivery()).
                $d->rejected_value = round($d->lines->sum(fn ($l) => $l->rejected * $l->unit_cost), 2);
                $d->adjustment = round($d->invoice_total - $d->goods_value, 2);
                $d->adjustment_note ??= null;
                $d->notes ??= null;
                $d->payable_id = $payables[$d->number]->id ?? null;
            })
            ->sortByDesc('date')
            ->values();
    }
}
