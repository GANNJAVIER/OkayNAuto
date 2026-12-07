<?php

namespace App\Services\Supplier;

use App\Enums\BalanceStatus;
use App\Enums\PaymentTerm;
use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Supplier profiles, agents, supplier product costs and accounts payable.
 *
 * Due dates are computed from the delivery date plus the payment term
 * (immediate, 30, 60 or 90 days).
 */
class SupplierService
{
    public function all(): Collection
    {
        return SampleData::collect([
            ['id' => 1, 'name' => 'Supplier A', 'agent' => 'Juan Dela Cruz', 'contact' => '0917 000 0001', 'terms' => PaymentTerm::Immediate, 'products_count' => 42, 'balance' => 0.00],
            ['id' => 2, 'name' => 'Supplier B', 'agent' => 'Maria Santos', 'contact' => '0917 000 0002', 'terms' => PaymentTerm::Net30, 'products_count' => 67, 'balance' => 18960.00],
            ['id' => 3, 'name' => 'Supplier C', 'agent' => 'Pedro Reyes', 'contact' => '0917 000 0003', 'terms' => PaymentTerm::Net60, 'products_count' => 35, 'balance' => 25400.00],
        ]);
    }

    public function find(int $id): object
    {
        $supplier = $this->all()->firstWhere('id', $id) ?? abort(404);

        $supplier->address = 'Supplier address';
        $supplier->email = null;
        $supplier->products = SampleData::collect([
            ['product' => 'Engine Oil 10W-40 (1L)', 'cost' => 235.00, 'last_ordered' => '2026-12-03'],
            ['product' => 'Oil Filter', 'cost' => 180.00, 'last_ordered' => '2026-12-03'],
            ['product' => 'ATF Dexron III (1L)', 'cost' => 260.00, 'last_ordered' => '2026-11-20'],
        ]);

        return $supplier;
    }

    /**
     * Supplier cost comparison for one product (illustrative data from the requirements).
     */
    public function priceComparison(): Collection
    {
        return SampleData::collect([
            ['supplier' => 'Supplier A', 'cost' => 250.00, 'terms' => PaymentTerm::Immediate],
            ['supplier' => 'Supplier B', 'cost' => 235.00, 'terms' => PaymentTerm::Net30],
            ['supplier' => 'Supplier C', 'cost' => 240.00, 'terms' => PaymentTerm::Net60],
        ]);
    }

    public function payables(): Collection
    {
        return SampleData::collect([
            ['id' => 1, 'supplier' => 'Supplier B', 'invoice' => 'INV-B-8812', 'delivery' => 'DR-0031', 'delivered_at' => '2026-12-06', 'due_date' => '2027-01-05', 'amount' => 18960.00, 'paid' => 0.00, 'status' => BalanceStatus::Unpaid],
            ['id' => 2, 'supplier' => 'Supplier C', 'invoice' => 'INV-C-3391', 'delivery' => 'DR-0029', 'delivered_at' => '2026-12-01', 'due_date' => '2027-01-30', 'amount' => 30400.00, 'paid' => 5000.00, 'status' => BalanceStatus::Partial],
            ['id' => 3, 'supplier' => 'Supplier B', 'invoice' => 'INV-B-8701', 'delivery' => 'DR-0024', 'delivered_at' => '2026-11-01', 'due_date' => '2026-12-01', 'amount' => 9400.00, 'paid' => 0.00, 'status' => BalanceStatus::Overdue],
            ['id' => 4, 'supplier' => 'Supplier A', 'invoice' => 'INV-A-1203', 'delivery' => 'DR-0030', 'delivered_at' => '2026-12-05', 'due_date' => '2026-12-05', 'amount' => 12800.00, 'paid' => 12800.00, 'status' => BalanceStatus::Paid],
        ]);
    }
}
