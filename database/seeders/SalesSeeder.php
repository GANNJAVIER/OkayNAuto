<?php

namespace Database\Seeders;

use App\Enums\ItemCondition;
use App\Enums\PaymentType;
use App\Enums\ReturnResolution;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Phase 3 sample records: the five trusted customers, the sales from August
 * to Dec 7 (credit sales are also Billing receipts) and three returns. Prices
 * and costs are the ones of the moment of each sale. Stock is not posted here:
 * products are seeded with their stock now and StockMovementSeeder writes the
 * ledger from these sales and returns.
 */
class SalesSeeder extends Seeder
{
    /**
     * What each product cost the store (per unit, by product id) from a given
     * time, newest first. Delivery DR-0031 on Dec 6 at 11:30 brought Bayview's
     * new prices, about 5% up; wipers got the same price list by hand.
     */
    private const COSTS = [
        '2026-12-06 11:30' => [1 => 240.00, 2 => 265.00, 3 => 180.00, 4 => 1050.00, 5 => 3400.00, 6 => 290.00, 7 => 420.00, 8 => 280.00, 9 => 610.00, 10 => 160.00],
        '2026-01-01 00:00' => [1 => 228.00, 2 => 252.00, 3 => 171.00, 4 => 998.00, 5 => 3230.00, 6 => 276.00, 7 => 399.00, 8 => 266.00, 9 => 580.00, 10 => 152.00],
    ];

    /** @var array<string, int> user ids by name */
    private array $users = [];

    public function run(): void
    {
        $this->users = DB::table('users')->pluck('id', 'name')->all();

        $this->customers();
        $this->sales();
        $this->returns();

        foreach (['customers', 'sales', 'sale_items', 'sale_returns', 'sale_return_items'] as $table) {
            DatabaseSeeder::syncIdSequence($table);
        }
    }

    private function user(?string $name): ?int
    {
        return $name === null ? null : ($this->users[$name] ?? throw new \RuntimeException("No user named $name."));
    }

    private function customers(): void
    {
        $customers = [
            ['id' => 1, 'name' => 'ABC Company', 'contact_person' => 'Carlos Mendoza', 'phone' => '0917 555 0101', 'address' => 'Purok 2, Brgy. Poblacion', 'approved_on' => '2026-03-14', 'notes' => 'Fleet of delivery vans; pays by check.'],
            ['id' => 2, 'name' => 'Rizal Trucking', 'contact_person' => 'Lito Rizal', 'phone' => '0918 555 0144', 'address' => 'National Highway, Brgy. San Roque', 'approved_on' => '2026-05-02', 'notes' => null],
            ['id' => 3, 'name' => 'Garcia Hardware', 'contact_person' => 'Elena Garcia', 'phone' => '0927 555 0178', 'address' => 'Rizal St., Brgy. Centro', 'approved_on' => '2026-06-20', 'notes' => null],
            ['id' => 4, 'name' => 'Santos Auto Repair', 'contact_person' => 'Ramon Santos', 'phone' => '0935 555 0112', 'address' => 'Mabini St., Brgy. Malinis', 'approved_on' => '2026-08-09', 'notes' => 'Sometimes pays ahead.'],
            ['id' => 5, 'name' => 'Lopez Transport', 'contact_person' => 'Grace Lopez', 'phone' => '0945 555 0190', 'address' => 'Bonifacio Ave., Brgy. Bagong Silang', 'approved_on' => '2026-11-30', 'notes' => 'New account.'],
        ];
        $owner = $this->user('Store Owner');

        DB::table('customers')->insert(array_map(fn (array $c) => $c + [
            'approved_by' => $owner, 'added_by' => $owner, 'created_at' => $c['approved_on'].' 09:00', 'updated_at' => $c['approved_on'].' 09:00',
        ], $customers));
    }

    private function sales(): void
    {
        $cash = PaymentType::Cash;
        $credit = PaymentType::Credit;
        $line = fn (int $product, int $quantity, float $price, ?int $released = null) => ['product_id' => $product, 'quantity' => $quantity, 'unit_price' => $price, 'released' => $released];

        $sales = [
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
            ['id' => 158, 'date' => '2026-12-06 10:50', 'customer_id' => null, 'payment_type' => $cash, 'cashier' => 'Maricel Dela Cruz', 'tendered' => 1500.00, 'items' => [$line(7, 2, 520), $line(10, 2, 200)]],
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

        foreach ($sales as $s) {
            $costs = self::COSTS[array_find_key(self::COSTS, fn ($_, $from) => $s['date'] >= $from)];
            $cancel = $s['cancellation'] ?? null;

            DB::table('sales')->insert([
                'id' => $s['id'], 'sold_at' => $s['date'], 'customer_id' => $s['customer_id'], 'payment_type' => $s['payment_type']->value,
                'cashier_id' => $this->user($s['cashier']), 'tendered' => $s['tendered'] ?? null,
                'discount' => $s['discount'] ?? 0, 'discount_reason' => $s['discount_reason'] ?? null,
                'discount_approved_by' => $this->user($s['discount_approved_by'] ?? null),
                'cancel_requested_at' => $cancel['requested_at'] ?? null, 'cancel_requested_by' => $this->user($cancel['requested_by'] ?? null),
                'cancel_reason' => $cancel['reason'] ?? null, 'cancel_decided_at' => $cancel['decided_at'] ?? null,
                'cancel_decided_by' => $this->user($cancel['decided_by'] ?? null), 'cancel_approved' => $cancel['approved'] ?? null,
                'cancel_decision_reason' => $cancel['decision_reason'] ?? null,
            ]);
            DB::table('sale_items')->insert(array_map(fn (array $l) => [
                'sale_id' => $s['id'], 'product_id' => $l['product_id'], 'quantity' => $l['quantity'], 'unit_price' => $l['unit_price'],
                'unit_cost' => $costs[$l['product_id']], 'released' => $l['released'] ?? $l['quantity'],
            ], $s['items']));
        }
    }

    private function returns(): void
    {
        [$sellable, $damaged] = [ItemCondition::Sellable, ItemCondition::Damaged];
        [$refund, $exchange] = [ReturnResolution::Refund, ReturnResolution::Exchange];

        $returns = [
            ['id' => 11, 'date' => '2026-12-02 16:00', 'sale_id' => 140, 'processed_by' => 'Joel Bautista', 'reason' => 'Spark plug cracked when it was installed.',
                'items' => [['product_id' => 7, 'quantity' => 1, 'condition' => $damaged, 'resolution' => $refund]]],
            ['id' => 12, 'date' => '2026-12-06 16:20', 'sale_id' => 146, 'processed_by' => 'Maricel Dela Cruz', 'reason' => "Wrong model for the customer's car. Box unopened.",
                'items' => [['product_id' => 6, 'quantity' => 1, 'condition' => $sellable, 'resolution' => $refund]]],
            ['id' => 13, 'date' => '2026-12-07 13:30', 'sale_id' => 159, 'processed_by' => 'Maricel Dela Cruz', 'reason' => 'Bottle was leaking.',
                'items' => [['product_id' => 1, 'quantity' => 1, 'condition' => $damaged, 'resolution' => $exchange]]],
        ];

        foreach ($returns as $r) {
            DB::table('sale_returns')->insert([
                'id' => $r['id'], 'sale_id' => $r['sale_id'], 'returned_at' => $r['date'], 'processed_by' => $this->user($r['processed_by']), 'reason' => $r['reason'],
            ]);
            DB::table('sale_return_items')->insert(array_map(fn (array $i) => [
                'sale_return_id' => $r['id'], 'product_id' => $i['product_id'], 'quantity' => $i['quantity'],
                'condition' => $i['condition']->value, 'resolution' => $i['resolution']->value,
            ], $r['items']));
        }
    }
}
