<?php

namespace App\Services\Purchasing;

use Illuminate\Support\Collection;

/**
 * The stored purchase orders and deliveries: one list that Purchasing and
 * Suppliers both read.
 *
 * Purchasing (PurchaseService) works out lines, values and statuses.
 * Suppliers (SupplierService) reads invoices() for Accounts Payable, so a
 * supplier invoice and its delivery can never disagree. This class has no
 * dependencies, so Suppliers can read it although Purchasing reads Suppliers.
 *
 * Frontend-first: in the backend phase these become the purchase_orders,
 * purchase_order_lines, deliveries and delivery_lines tables; keep the method
 * names and returned shapes.
 */
class PurchaseRecords
{
    /**
     * One supplier invoice per delivery: invoice number, supplier, delivery,
     * order, invoice date (the delivery day) and amount (the invoice total).
     *
     * @return Collection<int, object>
     */
    public function invoices(): Collection
    {
        $orders = collect($this->orderRows())->keyBy('id');

        return collect($this->deliveryRows())->map(fn ($d) => (object) [
            'delivery_id' => $d['id'],
            'delivery_ref' => PurchaseService::deliveryNumber($d['id']),
            'po_ref' => PurchaseService::orderNumber($d['order_id']),
            'supplier_id' => $orders[$d['order_id']]['supplier_id'],
            'invoice' => $d['invoice'],
            'invoice_date' => substr($d['date'], 0, 10),
            'amount' => (float) $d['invoice_total'],
        ])->values();
    }

    /**
     * Sample purchase orders. Costs before Dec 6 are the older costs; Bayview's
     * new prices (about 5% higher) came with DR-0031 on Dec 6 and became every
     * product's current cost, which Sales uses from then on.
     *
     * @return array<int, array<string, mixed>>
     */
    public function orderRows(): array
    {
        $line = fn (int $product, int $quantity, float $cost) => ['product_id' => $product, 'quantity' => $quantity, 'unit_cost' => $cost];
        $owner = 'Store Owner';

        return [
            ['id' => 45, 'supplier_id' => 4, 'date' => '2026-08-14', 'ordered_at' => '2026-08-14 10:00', 'expected' => '2026-08-20', 'ordered_by' => $owner, 'notes' => null,
                'lines' => [$line(5, 11, 3230), $line(10, 8, 152), $line(4, 6, 998)]],
            ['id' => 49, 'supplier_id' => 3, 'date' => '2026-09-22', 'ordered_at' => '2026-09-22 09:30', 'expected' => '2026-09-28', 'ordered_by' => $owner, 'notes' => null,
                'lines' => [$line(1, 3, 228), $line(4, 5, 998), $line(6, 5, 276), $line(7, 4, 399), $line(5, 5, 3230)]],
            ['id' => 52, 'supplier_id' => 2, 'date' => '2026-10-28', 'ordered_at' => '2026-10-28 14:15', 'expected' => '2026-11-01', 'ordered_by' => $owner, 'notes' => null,
                'lines' => [$line(3, 2, 171), $line(4, 5, 998), $line(7, 4, 399), $line(9, 4, 580), $line(10, 1, 152)]],
            ['id' => 55, 'supplier_id' => 1, 'date' => '2026-11-10', 'ordered_at' => '2026-11-10 09:05', 'expected' => '2026-11-12', 'ordered_by' => $owner, 'notes' => 'Pay on delivery.',
                'lines' => [$line(2, 5, 252), $line(9, 5, 580)]],
            ['id' => 56, 'supplier_id' => 2, 'date' => '2026-11-10', 'ordered_at' => '2026-11-10 09:20', 'expected' => '2026-11-14', 'ordered_by' => $owner, 'notes' => null,
                'lines' => [$line(3, 2, 171), $line(4, 9, 998), $line(6, 5, 276), $line(7, 4, 399)]],
            ['id' => 57, 'supplier_id' => 4, 'date' => '2026-11-15', 'ordered_at' => '2026-11-15 11:40', 'expected' => '2026-11-20', 'ordered_by' => $owner,
                'notes' => 'Supplier will send the last 4 batteries when its stock arrives.',
                'lines' => [$line(5, 20, 3230), $line(8, 12, 266), $line(10, 2, 152)]],
            ['id' => 58, 'supplier_id' => 3, 'date' => '2026-11-26', 'ordered_at' => '2026-11-26 15:30', 'expected' => '2026-12-01', 'ordered_by' => $owner, 'notes' => null,
                'lines' => [$line(1, 24, 228), $line(4, 8, 998), $line(5, 5, 3230), $line(6, 5, 276)]],
            ['id' => 59, 'supplier_id' => 1, 'date' => '2026-12-02', 'ordered_at' => '2026-12-02 09:10', 'expected' => '2026-12-04', 'ordered_by' => $owner, 'notes' => null,
                'lines' => [$line(1, 24, 232)],
                'cancellation' => ['at' => '2026-12-03 10:40', 'by' => $owner, 'reason' => 'Northstar has no engine oil until January.']],
            ['id' => 60, 'supplier_id' => 1, 'date' => '2026-12-04', 'ordered_at' => '2026-12-04 16:00', 'expected' => '2026-12-05', 'ordered_by' => $owner, 'notes' => 'Pay on delivery.',
                'lines' => [$line(2, 3, 252), $line(9, 10, 580)]],
            ['id' => 61, 'supplier_id' => 2, 'date' => '2026-12-05', 'ordered_at' => '2026-12-05 09:00', 'expected' => '2026-12-06', 'ordered_by' => $owner, 'notes' => null,
                'lines' => [$line(1, 1, 228), $line(2, 2, 252), $line(3, 9, 171), $line(4, 3, 998), $line(5, 3, 3230),
                    $line(6, 7, 276), $line(7, 1, 399), $line(9, 1, 580), $line(10, 1, 152)]],
            ['id' => 62, 'supplier_id' => 2, 'date' => '2026-12-07', 'ordered_at' => '2026-12-07 10:15', 'expected' => '2026-12-10', 'ordered_by' => $owner,
                'notes' => 'Wipers are out of stock; 2 are owed to a customer (SR-0167).',
                'lines' => [$line(8, 10, 280), $line(4, 4, 1050)]],
        ];
    }

    /**
     * Sample deliveries. invoice_total is the supplier's invoice (accounts
     * payable); a small difference from the goods is a delivery charge or a
     * discount, explained in adjustment_note.
     *
     * @return array<int, array<string, mixed>>
     */
    public function deliveryRows(): array
    {
        $ana = 'Ana Reyes';
        $line = fn (int $product, int $accepted, float $cost, int $rejected = 0, ?string $reason = null) => array_filter(
            ['product_id' => $product, 'accepted' => $accepted, 'unit_cost' => $cost, 'rejected' => $rejected, 'reject_reason' => $reason],
            fn ($v) => $v !== null,
        );

        return [
            ['id' => 18, 'order_id' => 45, 'date' => '2026-08-20 10:30', 'received_by' => $ana, 'invoice' => 'INV-D-0552', 'invoice_total' => 42750.00,
                'adjustment_note' => 'Delivery charge', 'lines' => [$line(5, 11, 3230), $line(10, 8, 152), $line(4, 6, 998)]],
            ['id' => 21, 'order_id' => 49, 'date' => '2026-09-28 13:00', 'received_by' => $ana, 'invoice' => 'INV-C-3302', 'invoice_total' => 24800.00,
                'lines' => [$line(1, 3, 228), $line(4, 5, 998), $line(6, 5, 276), $line(7, 4, 399), $line(5, 5, 3230)]],
            ['id' => 24, 'order_id' => 52, 'date' => '2026-11-01 09:45', 'received_by' => $ana, 'invoice' => 'INV-B-8701', 'invoice_total' => 9400.00,
                'lines' => [$line(3, 2, 171), $line(4, 5, 998), $line(7, 4, 399), $line(9, 4, 580), $line(10, 1, 152)]],
            ['id' => 26, 'order_id' => 55, 'date' => '2026-11-12 10:20', 'received_by' => $ana, 'invoice' => 'INV-A-1188', 'invoice_total' => 4250.00,
                'adjustment_note' => 'Delivery charge', 'lines' => [$line(2, 5, 252), $line(9, 5, 580)]],
            ['id' => 27, 'order_id' => 56, 'date' => '2026-11-14 15:10', 'received_by' => $ana, 'invoice' => 'INV-B-8790', 'invoice_total' => 12300.00,
                'lines' => [$line(3, 2, 171), $line(4, 9, 998), $line(6, 5, 276), $line(7, 4, 399)]],
            ['id' => 28, 'order_id' => 57, 'date' => '2026-11-20 11:00', 'received_by' => $ana, 'invoice' => 'INV-D-0601', 'invoice_total' => 55200.00,
                'adjustment_note' => 'Delivery charge', 'lines' => [$line(5, 16, 3230), $line(8, 12, 266), $line(10, 2, 152)]],
            ['id' => 29, 'order_id' => 58, 'date' => '2026-12-01 08:45', 'received_by' => $ana, 'invoice' => 'INV-C-3391', 'invoice_total' => 30400.00,
                'adjustment_note' => 'Supplier rounded the invoice down',
                'lines' => [$line(1, 24, 228), $line(4, 8, 998), $line(5, 5, 3230), $line(6, 3, 276, 2, 'damaged')]],
            ['id' => 30, 'order_id' => 60, 'date' => '2026-12-05 14:10', 'received_by' => $ana, 'invoice' => 'INV-A-1207', 'invoice_total' => 6000.00,
                'adjustment_note' => 'Delivery charge', 'lines' => [$line(2, 3, 252), $line(9, 9, 580, 1, 'damaged')]],
            ['id' => 31, 'order_id' => 61, 'date' => '2026-12-06 11:30', 'received_by' => $ana, 'invoice' => 'INV-B-8812', 'invoice_total' => 18960.00,
                'notes' => 'New Bayview price list: costs about 5% higher. Product costs and prices updated.',
                'lines' => [$line(1, 1, 240), $line(2, 2, 265), $line(3, 9, 180), $line(4, 3, 1050), $line(5, 3, 3400),
                    $line(6, 7, 290), $line(7, 1, 420), $line(9, 1, 610), $line(10, 1, 160)]],
        ];
    }
}
