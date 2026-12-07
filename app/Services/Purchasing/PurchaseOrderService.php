<?php

namespace App\Services\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Purchase orders, delivery receiving and supplier returns.
 *
 * Track ordered, received, accepted and rejected quantities separately so that
 * partial, damaged or incorrect deliveries are supported.
 */
class PurchaseOrderService
{
    public function all(): Collection
    {
        return SampleData::collect([
            ['id' => 31, 'reference' => 'PO-0031', 'supplier' => 'Supplier B', 'date' => '2026-12-03', 'expected_date' => '2026-12-06', 'status' => PurchaseOrderStatus::Received, 'items_count' => 3, 'total' => 18960.00],
            ['id' => 32, 'reference' => 'PO-0032', 'supplier' => 'Supplier A', 'date' => '2026-12-04', 'expected_date' => '2026-12-08', 'status' => PurchaseOrderStatus::PartiallyReceived, 'items_count' => 2, 'total' => 12800.00],
            ['id' => 33, 'reference' => 'PO-0033', 'supplier' => 'Supplier C', 'date' => '2026-12-06', 'expected_date' => '2026-12-10', 'status' => PurchaseOrderStatus::Ordered, 'items_count' => 4, 'total' => 25400.00],
            ['id' => 34, 'reference' => 'PO-0034', 'supplier' => 'Supplier B', 'date' => '2026-12-07', 'expected_date' => null, 'status' => PurchaseOrderStatus::Draft, 'items_count' => 1, 'total' => 3200.00],
        ]);
    }

    public function find(int $id): object
    {
        $order = $this->all()->firstWhere('id', $id) ?? abort(404);

        $order->payment_terms = '30 days';
        $order->notes = 'Ordered through supplier agent via Messenger.';
        $order->items = SampleData::collect([
            ['product' => 'Engine Oil 10W-40 (1L)', 'unit' => 'box (12)', 'ordered' => 4, 'received' => 4, 'rejected' => 0, 'unit_cost' => 2820.00],
            ['product' => 'Oil Filter', 'unit' => 'piece', 'ordered' => 20, 'received' => 12, 'rejected' => 1, 'unit_cost' => 180.00],
        ])->map(function ($item) {
            $item->total = $item->ordered * $item->unit_cost;

            return $item;
        });

        return $order;
    }

    public function deliveries(): Collection
    {
        return SampleData::collect([
            ['reference' => 'DR-0031', 'purchase_order' => 'PO-0031', 'supplier' => 'Supplier B', 'date' => '2026-12-06', 'accepted' => 28, 'rejected' => 0, 'received_by' => 'Inventory'],
            ['reference' => 'DR-0030', 'purchase_order' => 'PO-0032', 'supplier' => 'Supplier A', 'date' => '2026-12-05', 'accepted' => 12, 'rejected' => 1, 'received_by' => 'Inventory'],
            ['reference' => 'DR-0029', 'purchase_order' => 'PO-0029', 'supplier' => 'Supplier C', 'date' => '2026-12-01', 'accepted' => 40, 'rejected' => 2, 'received_by' => 'Owner'],
        ]);
    }

    public function returns(): Collection
    {
        return SampleData::collect([
            ['reference' => 'SRT-0005', 'supplier' => 'Supplier A', 'delivery' => 'DR-0030', 'product' => 'Oil Filter', 'quantity' => 1, 'reason' => 'Damaged', 'date' => '2026-12-05', 'status' => 'Pending approval'],
            ['reference' => 'SRT-0004', 'supplier' => 'Supplier C', 'delivery' => 'DR-0029', 'product' => 'Brake Pads (Front)', 'quantity' => 2, 'reason' => 'Incorrect item', 'date' => '2026-12-02', 'status' => 'Replaced'],
        ]);
    }
}
