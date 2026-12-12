<?php

namespace App\Services\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Enums\RejectReason;
use App\Enums\SupplierStatus;
use App\Services\Inventory\ProductService;
use App\Services\Suppliers\SupplierService;
use App\Support\DocumentNumber;
use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Purchasing: purchase orders and the deliveries received against them.
 *
 * The stored orders and deliveries are in PurchaseRecords (sample data until
 * the backend phase); this service works out lines, values and statuses.
 *
 * Rules (docs/CONVENTIONS.md, section 14):
 * - Products are Inventory's products. Every order and delivery line stores
 *   its own unit cost; a delivery at a new cost changes the product's cost.
 * - Outstanding = ordered − accepted − rejected. Rejected items go back with
 *   the driver: they are not stocked and not paid for.
 * - Every delivery is one supplier invoice in Suppliers: Accounts Payable
 *   reads it from PurchaseRecords::invoices(), so they always agree.
 * - Accepted items are a stock-in in Inventory (source "Delivery").
 */
class PurchaseService
{
    public function __construct(
        private ProductService $products,
        private SupplierService $suppliers,
        private PurchaseRecords $records,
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
        return self::orderNumber($this->allOrders()->max('id') + 1);
    }

    public function nextDeliveryNumber(): string
    {
        return self::deliveryNumber($this->allDeliveries()->max('id') + 1);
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
            'cost' => $p->cost, 'stock' => $p->stock,
        ])->values();
    }

    /**
     * Suppliers that can receive new orders (inactive ones cannot).
     *
     * @return array<int, string> id => name
     */
    public function activeSuppliers(): array
    {
        return $this->suppliers->profiles()
            ->where('status', SupplierStatus::Active)
            ->sortBy('name')
            ->pluck('name', 'id')
            ->all();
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
                $d->adjustment = round($d->invoice_total - $d->goods_value, 2);
                $d->adjustment_note ??= null;
                $d->notes ??= null;
                $d->payable_id = $payables[$d->number]->id ?? null;
            })
            ->sortByDesc('date')
            ->values();
    }
}
