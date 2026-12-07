<?php

namespace App\Services\Inventory;

use App\Enums\StockMovementType;
use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Stock movements (stock-in, stock-out, adjustments, returns) and physical counts.
 *
 * Business rules to enforce later:
 * - Stock increases only when delivered goods are accepted (Purchasing).
 * - Stock decreases when goods are released, regardless of payment status (Sales).
 * - Only sellable returned items are restocked.
 */
class StockService
{
    public function movements(): Collection
    {
        return SampleData::collect([
            ['date' => '2026-12-07 09:12', 'product' => 'Engine Oil 10W-40 (1L)', 'type' => StockMovementType::StockOut, 'quantity' => -2, 'reference' => 'SR-0142', 'user' => 'Cashier', 'balance' => 48],
            ['date' => '2026-12-06 15:40', 'product' => 'Oil Filter', 'type' => StockMovementType::StockOut, 'quantity' => -1, 'reference' => 'SR-0141', 'user' => 'Cashier', 'balance' => 4],
            ['date' => '2026-12-06 10:05', 'product' => 'Engine Oil 10W-40 (1L)', 'type' => StockMovementType::StockIn, 'quantity' => 24, 'reference' => 'DR-0031', 'user' => 'Inventory', 'balance' => 50],
            ['date' => '2026-12-05 17:30', 'product' => 'Brake Pads (Front)', 'type' => StockMovementType::Adjustment, 'quantity' => -1, 'reference' => 'CNT-0008', 'user' => 'Owner', 'balance' => 9],
            ['date' => '2026-12-04 11:20', 'product' => 'Air Filter', 'type' => StockMovementType::Return, 'quantity' => 1, 'reference' => 'RT-0004', 'user' => 'Cashier', 'balance' => 15],
        ]);
    }

    public function counts(): Collection
    {
        return SampleData::collect([
            ['id' => 8, 'reference' => 'CNT-0008', 'date' => '2026-12-05', 'scope' => 'Fast-moving items (weekly)', 'items' => 18, 'variances' => 1, 'status' => 'Approved', 'counted_by' => 'Owner'],
            ['id' => 7, 'reference' => 'CNT-0007', 'date' => '2026-11-30', 'scope' => 'All stock (monthly)', 'items' => 139, 'variances' => 3, 'status' => 'Approved', 'counted_by' => 'Inventory'],
            ['id' => 6, 'reference' => 'CNT-0006', 'date' => '2026-11-28', 'scope' => 'Fast-moving items (weekly)', 'items' => 18, 'variances' => 0, 'status' => 'Approved', 'counted_by' => 'Inventory'],
        ]);
    }
}
