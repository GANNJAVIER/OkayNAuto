<?php

namespace App\Services\Purchasing;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The stored purchase orders and deliveries: one list that Purchasing and
 * Suppliers both read.
 *
 * Purchasing (PurchaseService) works out lines, values and statuses.
 * Suppliers (SupplierService) reads invoices() for Accounts Payable, so a
 * supplier invoice and its delivery can never disagree. This class has no
 * dependencies, so Suppliers can read it although Purchasing reads Suppliers.
 *
 * Backend phase 2: read from purchase_orders, purchase_order_lines,
 * deliveries, delivery_lines and supplier_invoices, once per request (the
 * class is scoped; a save calls refresh()).
 */
class PurchaseRecords
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $orders = null;

    /** @var array<int, array<string, mixed>>|null */
    private ?array $deliveries = null;

    /**
     * One supplier invoice per delivery: payable id, invoice number, supplier,
     * delivery, order, invoice date (the delivery day), amount (the invoice
     * total) and what supplier returns credited against it.
     *
     * @return Collection<int, object>
     */
    public function invoices(): Collection
    {
        $orders = collect($this->orderRows())->keyBy('id');
        $credited = DB::table('supplier_return_lines')
            ->join('supplier_returns', 'supplier_returns.id', '=', 'supplier_return_lines.supplier_return_id')
            ->where('supplier_returns.resolution', 'credit')
            ->groupBy('supplier_returns.delivery_id')
            ->selectRaw('supplier_returns.delivery_id, sum(supplier_return_lines.quantity * supplier_return_lines.unit_cost) as total')
            ->pluck('total', 'delivery_id');

        return collect($this->deliveryRows())->map(fn ($d) => (object) [
            'id' => $d['invoice_id'],
            'delivery_id' => $d['id'],
            'delivery_ref' => PurchaseService::deliveryNumber($d['id']),
            'po_ref' => PurchaseService::orderNumber($d['order_id']),
            'supplier_id' => $orders[$d['order_id']]['supplier_id'],
            'invoice' => $d['invoice'],
            'invoice_date' => substr($d['date'], 0, 10),
            'amount' => (float) $d['invoice_total'],
            'credited' => round((float) ($credited[$d['id']] ?? 0), 2),
        ])->values();
    }

    /**
     * Purchase orders with their lines; a cancelled or closed order has its
     * cancellation (when, by whom, why).
     *
     * @return array<int, array<string, mixed>>
     */
    public function orderRows(): array
    {
        if ($this->orders !== null) {
            return $this->orders;
        }

        $lines = DB::table('purchase_order_lines')->orderBy('id')->get()->groupBy('purchase_order_id');
        $names = DB::table('users')->pluck('name', 'id');

        return $this->orders = DB::table('purchase_orders')->orderBy('id')->get()->map(fn ($o) => [
            'id' => (int) $o->id,
            'supplier_id' => (int) $o->supplier_id,
            'date' => (string) $o->date,
            'ordered_at' => substr((string) $o->ordered_at, 0, 16),
            'expected' => $o->expected === null ? null : (string) $o->expected,
            'ordered_by' => $names[$o->ordered_by] ?? 'System',
            'notes' => $o->notes,
            'lines' => $lines->get($o->id, collect())->map(fn ($l) => [
                'product_id' => (int) $l->product_id, 'quantity' => (int) $l->quantity, 'unit_cost' => (float) $l->unit_cost,
            ])->values()->all(),
            'cancellation' => $o->cancelled_at === null ? null : [
                'at' => substr((string) $o->cancelled_at, 0, 16), 'by' => $names[$o->cancelled_by] ?? 'System', 'reason' => $o->cancel_reason,
            ],
        ])->all();
    }

    /**
     * Deliveries with their lines and invoice. invoice_total is the supplier's
     * invoice (accounts payable); a difference from the goods is explained in
     * adjustment_note.
     *
     * @return array<int, array<string, mixed>>
     */
    public function deliveryRows(): array
    {
        if ($this->deliveries !== null) {
            return $this->deliveries;
        }

        $lines = DB::table('delivery_lines')->orderBy('id')->get()->groupBy('delivery_id');

        return $this->deliveries = DB::table('deliveries')
            ->join('supplier_invoices', 'supplier_invoices.delivery_id', '=', 'deliveries.id')
            ->join('users', 'users.id', '=', 'deliveries.received_by')
            ->orderBy('deliveries.id')
            ->get(['deliveries.*', 'supplier_invoices.id as invoice_id', 'supplier_invoices.invoice', 'supplier_invoices.amount',
                'supplier_invoices.adjustment_note', 'users.name as received_by_name'])
            ->map(fn ($d) => [
                'id' => (int) $d->id,
                'order_id' => (int) $d->purchase_order_id,
                'date' => substr((string) $d->received_at, 0, 16),
                'received_by' => $d->received_by_name,
                'invoice_id' => (int) $d->invoice_id,
                'invoice' => $d->invoice,
                'invoice_total' => (float) $d->amount,
                'adjustment_note' => $d->adjustment_note,
                'notes' => $d->notes,
                'lines' => $lines->get($d->id, collect())->map(fn ($l) => [
                    'product_id' => (int) $l->product_id, 'accepted' => (int) $l->accepted, 'unit_cost' => (float) $l->unit_cost,
                    'rejected' => (int) $l->rejected, 'reject_reason' => $l->reject_reason,
                ])->values()->all(),
            ])->all();
    }

    /**
     * Read the orders and deliveries again after a save.
     */
    public function refresh(): void
    {
        $this->orders = $this->deliveries = null;
    }
}
