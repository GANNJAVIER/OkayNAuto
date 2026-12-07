<?php

namespace App\Services\Sales;

use App\Enums\PaymentType;
use App\Enums\SaleStatus;
use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Cash and credit sales, releases, pending items, returns and exchanges.
 *
 * Track ordered, released and pending quantities per line item. Store the
 * selling price at the time of sale (historical value), not a reference.
 */
class SaleService
{
    public function all(): Collection
    {
        return SampleData::collect([
            ['id' => 142, 'reference' => 'SR-0142', 'date' => '2026-12-07 09:12', 'customer' => 'Walk-in', 'payment_type' => PaymentType::Cash, 'status' => SaleStatus::Completed, 'total' => 640.00, 'cashier' => 'Cashier'],
            ['id' => 141, 'reference' => 'SR-0141', 'date' => '2026-12-06 15:40', 'customer' => 'ABC Company', 'payment_type' => PaymentType::Credit, 'status' => SaleStatus::PartiallyReleased, 'total' => 4210.00, 'cashier' => 'Cashier'],
            ['id' => 140, 'reference' => 'SR-0140', 'date' => '2026-12-06 11:02', 'customer' => 'Walk-in', 'payment_type' => PaymentType::Cash, 'status' => SaleStatus::Completed, 'total' => 3950.00, 'cashier' => 'Owner'],
            ['id' => 139, 'reference' => 'SR-0139', 'date' => '2026-12-05 16:45', 'customer' => 'Rizal Trucking', 'payment_type' => PaymentType::Credit, 'status' => SaleStatus::Completed, 'total' => 7200.00, 'cashier' => 'Cashier'],
            ['id' => 138, 'reference' => 'SR-0138', 'date' => '2026-12-05 10:30', 'customer' => 'Walk-in', 'payment_type' => PaymentType::Cash, 'status' => SaleStatus::Cancelled, 'total' => 450.00, 'cashier' => 'Cashier'],
        ]);
    }

    public function find(int $id): object
    {
        $sale = $this->all()->firstWhere('id', $id) ?? abort(404);

        $sale->discount = 50.00;
        $sale->items = SampleData::collect([
            ['product' => 'Engine Oil 10W-40 (1L)', 'quantity' => 4, 'released' => 4, 'price' => 320.00],
            ['product' => 'Oil Filter', 'quantity' => 2, 'released' => 1, 'price' => 260.00],
            ['product' => 'Brake Pads (Front)', 'quantity' => 2, 'released' => 2, 'price' => 1350.00],
        ])->map(function ($item) {
            $item->pending = $item->quantity - $item->released;
            $item->total = $item->quantity * $item->price;

            return $item;
        });
        $sale->subtotal = $sale->items->sum('total');

        return $sale;
    }

    public function returns(): Collection
    {
        return SampleData::collect([
            ['reference' => 'RT-0004', 'sale' => 'SR-0133', 'date' => '2026-12-04', 'product' => 'Air Filter', 'quantity' => 1, 'type' => 'Exchange', 'condition' => 'Sellable', 'status' => 'Approved'],
            ['reference' => 'RT-0003', 'sale' => 'SR-0120', 'date' => '2026-11-28', 'product' => 'Headlight Bulb H4 12V', 'quantity' => 1, 'type' => 'Return', 'condition' => 'Defective', 'status' => 'Pending approval'],
        ]);
    }

    /**
     * Daily sales totals for the dashboard chart.
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public function dailyTotals(): array
    {
        return [
            'labels' => ['Dec 1', 'Dec 2', 'Dec 3', 'Dec 4', 'Dec 5', 'Dec 6', 'Dec 7'],
            'values' => [12450, 9800, 15320, 11040, 18760, 14200, 6590],
        ];
    }

    public function bestSellers(): Collection
    {
        return SampleData::collect([
            ['product' => 'Engine Oil 10W-40 (1L)', 'quantity' => 86, 'revenue' => 27520.00],
            ['product' => 'Oil Filter', 'quantity' => 41, 'revenue' => 10660.00],
            ['product' => 'ATF Dexron III (1L)', 'quantity' => 33, 'revenue' => 11220.00],
            ['product' => 'Brake Pads (Front)', 'quantity' => 14, 'revenue' => 18900.00],
            ['product' => 'Wiper Blade 22"', 'quantity' => 12, 'revenue' => 4560.00],
        ]);
    }
}
