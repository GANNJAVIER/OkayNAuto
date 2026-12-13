<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The sample purchase orders, deliveries (with their supplier invoices),
 * supplier payments and supplier returns. Costs before Dec 6 are the older
 * costs; Bayview's new prices (about 5% higher) came with DR-0031 on Dec 6 and
 * became every product's current cost (InventorySeeder's price history).
 *
 * Stock is not changed here: InventorySeeder sets the stock on hand and
 * StockMovementSeeder writes these deliveries and returns into the ledger.
 */
class PurchasingSeeder extends Seeder
{
    public function run(): void
    {
        $user = DB::table('users')->pluck('id', 'name');
        $owner = $user['Store Owner'] ?? throw new \RuntimeException('No user "Store Owner".');
        $ana = $user['Ana Reyes'] ?? throw new \RuntimeException('No user "Ana Reyes".');

        $this->orders($owner);
        $this->deliveries($ana);
        DB::table('supplier_payments')->insert($this->payments($owner));
        $this->returns($ana);

        foreach (['purchase_orders', 'purchase_order_lines', 'deliveries', 'delivery_lines', 'supplier_invoices', 'supplier_payments', 'supplier_returns', 'supplier_return_lines'] as $table) {
            DatabaseSeeder::syncIdSequence($table);
        }
    }

    private function orders(int $owner): void
    {
        $line = fn (int $product, int $quantity, float $cost) => ['product_id' => $product, 'quantity' => $quantity, 'unit_cost' => $cost];

        // [id, supplier, date, ordered at, expected, notes, lines, cancellation]
        $orders = [
            [45, 4, '2026-08-14', '10:00', '2026-08-20', null, [$line(5, 11, 3230), $line(10, 8, 152), $line(4, 6, 998)]],
            [49, 3, '2026-09-22', '09:30', '2026-09-28', null, [$line(1, 3, 228), $line(4, 5, 998), $line(6, 5, 276), $line(7, 4, 399), $line(5, 5, 3230)]],
            [52, 2, '2026-10-28', '14:15', '2026-11-01', null, [$line(3, 2, 171), $line(4, 5, 998), $line(7, 4, 399), $line(9, 4, 580), $line(10, 1, 152)]],
            [55, 1, '2026-11-10', '09:05', '2026-11-12', null, [$line(2, 5, 252), $line(9, 5, 580)]],
            [56, 2, '2026-11-10', '09:20', '2026-11-14', null, [$line(3, 2, 171), $line(4, 9, 998), $line(6, 5, 276), $line(7, 4, 399)]],
            [57, 4, '2026-11-15', '11:40', '2026-11-20', 'Supplier will send the last 4 batteries when its stock arrives.',
                [$line(5, 20, 3230), $line(8, 12, 266), $line(10, 2, 152)]],
            [58, 3, '2026-11-26', '15:30', '2026-12-01', null, [$line(1, 24, 228), $line(4, 8, 998), $line(5, 5, 3230), $line(6, 5, 276)]],
            [59, 1, '2026-12-02', '09:10', '2026-12-04', null, [$line(1, 24, 232)],
                ['2026-12-03 10:40', 'Northstar has no engine oil until January.']],
            [60, 1, '2026-12-04', '16:00', '2026-12-05', null, [$line(2, 3, 252), $line(9, 10, 580)]],
            [61, 2, '2026-12-05', '09:00', '2026-12-06', null, [$line(1, 1, 228), $line(2, 2, 252), $line(3, 9, 171), $line(4, 3, 998), $line(5, 3, 3230),
                $line(6, 7, 276), $line(7, 1, 399), $line(9, 1, 580), $line(10, 1, 152)]],
            [62, 2, '2026-12-07', '10:15', '2026-12-10', 'Wipers are out of stock; 2 are owed to a customer (SR-0167).',
                [$line(8, 10, 280), $line(4, 4, 1050)]],
        ];

        foreach ($orders as $order) {
            [$id, $supplier, $date, $time, $expected, $notes, $lines] = $order;
            $cancel = $order[7] ?? null;
            DB::table('purchase_orders')->insert([
                'id' => $id, 'supplier_id' => $supplier, 'date' => $date, 'ordered_at' => "$date $time", 'expected' => $expected,
                'notes' => $notes, 'ordered_by' => $owner,
                'cancelled_at' => $cancel[0] ?? null, 'cancelled_by' => $cancel ? $owner : null, 'cancel_reason' => $cancel[1] ?? null,
            ]);
            foreach ($lines as $l) {
                DB::table('purchase_order_lines')->insert(['purchase_order_id' => $id] + $l);
            }
        }
    }

    /**
     * Deliveries and their invoices. The invoice total is what the supplier
     * billed; a small difference from the goods is a delivery charge or a
     * discount, explained in the adjustment note. Invoice (payable) ids are
     * the Accounts Payable ids the screens and tests use.
     */
    private function deliveries(int $ana): void
    {
        $line = fn (int $product, int $accepted, float $cost, int $rejected = 0, ?string $reason = null) => [
            'product_id' => $product, 'accepted' => $accepted, 'unit_cost' => $cost, 'rejected' => $rejected, 'reject_reason' => $reason,
        ];

        // [delivery id, order, received at, supplier, invoice id, invoice, total, adjustment note, notes, lines]
        $deliveries = [
            [18, 45, '2026-08-20 10:30', 4, 2, 'INV-D-0552', 42750.00, 'Delivery charge', null, [$line(5, 11, 3230), $line(10, 8, 152), $line(4, 6, 998)]],
            [21, 49, '2026-09-28 13:00', 3, 7, 'INV-C-3302', 24800.00, null, null,
                [$line(1, 3, 228), $line(4, 5, 998), $line(6, 5, 276), $line(7, 4, 399), $line(5, 5, 3230)]],
            [24, 52, '2026-11-01 09:45', 2, 1, 'INV-B-8701', 9400.00, null, null,
                [$line(3, 2, 171), $line(4, 5, 998), $line(7, 4, 399), $line(9, 4, 580), $line(10, 1, 152)]],
            [26, 55, '2026-11-12 10:20', 1, 9, 'INV-A-1188', 4250.00, 'Delivery charge', null, [$line(2, 5, 252), $line(9, 5, 580)]],
            [27, 56, '2026-11-14 15:10', 2, 5, 'INV-B-8790', 12300.00, null, null,
                [$line(3, 2, 171), $line(4, 9, 998), $line(6, 5, 276), $line(7, 4, 399)]],
            [28, 57, '2026-11-20 11:00', 4, 8, 'INV-D-0601', 55200.00, 'Delivery charge', null,
                [$line(5, 16, 3230), $line(8, 12, 266), $line(10, 2, 152)]],
            [29, 58, '2026-12-01 08:45', 3, 4, 'INV-C-3391', 30400.00, 'Supplier rounded the invoice down', null,
                [$line(1, 24, 228), $line(4, 8, 998), $line(5, 5, 3230), $line(6, 3, 276, 2, 'damaged')]],
            [30, 60, '2026-12-05 14:10', 1, 6, 'INV-A-1207', 6000.00, 'Delivery charge', null, [$line(2, 3, 252), $line(9, 9, 580, 1, 'damaged')]],
            [31, 61, '2026-12-06 11:30', 2, 3, 'INV-B-8812', 18960.00, null, 'New Bayview price list: costs about 5% higher. Product costs and prices updated.',
                [$line(1, 1, 240), $line(2, 2, 265), $line(3, 9, 180), $line(4, 3, 1050), $line(5, 3, 3400),
                    $line(6, 7, 290), $line(7, 1, 420), $line(9, 1, 610), $line(10, 1, 160)]],
        ];

        foreach ($deliveries as [$id, $order, $at, $supplier, $invoiceId, $invoice, $total, $adjustment, $notes, $lines]) {
            DB::table('deliveries')->insert([
                'id' => $id, 'purchase_order_id' => $order, 'received_at' => $at, 'received_by' => $ana, 'notes' => $notes, 'created_at' => $at,
            ]);
            foreach ($lines as $l) {
                DB::table('delivery_lines')->insert(['delivery_id' => $id] + $l);
            }
            DB::table('supplier_invoices')->insert([
                'id' => $invoiceId, 'delivery_id' => $id, 'supplier_id' => $supplier, 'invoice' => $invoice,
                'invoice_date' => substr($at, 0, 10), 'amount' => $total, 'adjustment_note' => $adjustment,
            ]);
        }
    }

    /**
     * Checks paid to suppliers. PAY-0039 was voided: recorded against the wrong invoice.
     *
     * @return array<int, array<string, mixed>>
     */
    private function payments(int $owner): array
    {
        // [payment no., invoice id, paid on, amount, check no., voided because]
        $rows = [
            [31, 2, '2026-10-15', 20000.00, 'MBTC 0045702', null],
            [33, 7, '2026-10-30', 10000.00, 'MBTC 0045790', null],
            [35, 9, '2026-11-12', 4250.00, 'MBTC 0045801', null],
            [37, 7, '2026-11-25', 14800.00, 'MBTC 0045811', null],
            [39, 5, '2026-12-02', 5000.00, 'MBTC 0045815', 'Recorded against the wrong invoice.'],
            [40, 4, '2026-12-03', 5000.00, 'MBTC 0045821', null],
            [41, 6, '2026-12-05', 6000.00, 'MBTC 0045822', null],
        ];

        return array_map(fn ($r) => [
            'id' => $r[0], 'supplier_invoice_id' => $r[1], 'paid_on' => $r[2], 'amount' => $r[3], 'method' => 'check', 'reference' => $r[4],
            'note' => null, 'recorded_by' => $owner, 'recorded_at' => "{$r[2]} 09:00",
            'status' => $r[5] ? 'voided' : 'posted', 'voided_at' => $r[5] ? "{$r[2]} 16:00" : null,
            'voided_by' => $r[5] ? $owner : null, 'void_reason' => $r[5],
        ], $rows);
    }

    private function returns(int $ana): void
    {
        $cost = fn (int $delivery, int $product) => DB::table('delivery_lines')->where(['delivery_id' => $delivery, 'product_id' => $product])->value('unit_cost');

        DB::table('supplier_returns')->insert([
            ['id' => 3, 'delivery_id' => 27, 'returned_at' => '2026-11-18 10:00', 'returned_by' => $ana, 'resolution' => 'replacement',
                'reason' => 'Cracked insulator on two plugs, found when unpacking for display.', 'replaced_at' => '2026-11-25 14:00', 'replaced_by' => $ana],
            ['id' => 4, 'delivery_id' => 29, 'returned_at' => '2026-12-04 16:00', 'returned_by' => $ana, 'resolution' => 'replacement',
                'reason' => 'Wrong size delivered.', 'replaced_at' => null, 'replaced_by' => null],
        ]);
        DB::table('supplier_return_lines')->insert([
            ['supplier_return_id' => 3, 'product_id' => 7, 'quantity' => 2, 'unit_cost' => $cost(27, 7)],
            ['supplier_return_id' => 4, 'product_id' => 4, 'quantity' => 1, 'unit_cost' => $cost(29, 4)],
        ]);
    }
}
