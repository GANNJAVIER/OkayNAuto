<?php

namespace App\Services\Inventory;

use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Product catalogue, categories, units and pricing.
 *
 * Frontend-first: returns sample data. Replace the bodies with Eloquent
 * queries (Product, Category, Unit models) when the database is ready;
 * keep the method signatures so controllers and views stay unchanged.
 */
class ProductService
{
    /**
     * Placeholder low-stock threshold. Client has no minimum levels yet
     * (pending decision); per-product thresholds may replace this.
     */
    public const DEFAULT_LOW_STOCK_THRESHOLD = 5;

    public function all(): Collection
    {
        return SampleData::collect($this->rows());
    }

    public function find(int $id): object
    {
        $row = collect($this->rows())->firstWhere('id', $id) ?? abort(404);

        $row['unit_conversions'] = [
            ['from_unit' => 'box', 'to_unit' => $row['unit'], 'quantity' => 12],
        ];
        $row['suppliers'] = [
            ['name' => 'Supplier A', 'cost' => $row['cost'] + 15, 'terms' => 'Immediate'],
            ['name' => 'Supplier B', 'cost' => $row['cost'], 'terms' => '30 days'],
            ['name' => 'Supplier C', 'cost' => $row['cost'] + 5, 'terms' => '60 days'],
        ];
        $row['price_history'] = [
            ['date' => '2026-09-01', 'cost' => $row['cost'] - 10, 'price' => $row['price'] - 20],
            ['date' => '2026-11-15', 'cost' => $row['cost'], 'price' => $row['price']],
        ];

        return SampleData::object($row);
    }

    public function lowStock(): Collection
    {
        return $this->all()->filter(fn ($p) => $p->stock <= self::DEFAULT_LOW_STOCK_THRESHOLD)->values();
    }

    public function categories(): Collection
    {
        return SampleData::collect([
            ['id' => 1, 'name' => 'Engine Oil & Lubricants', 'products_count' => 24],
            ['id' => 2, 'name' => 'Filters', 'products_count' => 31],
            ['id' => 3, 'name' => 'Batteries', 'products_count' => 9],
            ['id' => 4, 'name' => 'Brakes', 'products_count' => 18],
            ['id' => 5, 'name' => 'Tires', 'products_count' => 15],
            ['id' => 6, 'name' => 'Accessories', 'products_count' => 42],
        ]);
    }

    /**
     * @return array<int, string>
     */
    public function units(): array
    {
        return ['piece', 'bottle', 'liter', 'box', 'set', 'pair'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        return [
            ['id' => 1, 'sku' => 'OIL-0001', 'part_number' => '10W40-1L', 'name' => 'Engine Oil 10W-40 (1L)', 'category' => 'Engine Oil & Lubricants', 'brand' => 'Shell Helix', 'unit' => 'bottle', 'cost' => 235.00, 'price' => 320.00, 'stock' => 48],
            ['id' => 2, 'sku' => 'OIL-0002', 'part_number' => '20W50-4L', 'name' => 'Engine Oil 20W-50 (4L)', 'category' => 'Engine Oil & Lubricants', 'brand' => 'Petron', 'unit' => 'bottle', 'cost' => 780.00, 'price' => 950.00, 'stock' => 12],
            ['id' => 3, 'sku' => 'FLT-0001', 'part_number' => '90915-YZZE1', 'name' => 'Oil Filter', 'category' => 'Filters', 'brand' => 'Toyota', 'unit' => 'piece', 'cost' => 180.00, 'price' => 260.00, 'stock' => 4],
            ['id' => 4, 'sku' => 'FLT-0002', 'part_number' => '17220-RNA', 'name' => 'Air Filter', 'category' => 'Filters', 'brand' => 'Honda', 'unit' => 'piece', 'cost' => 320.00, 'price' => 450.00, 'stock' => 15],
            ['id' => 5, 'sku' => 'BAT-0001', 'part_number' => 'NS40ZL', 'name' => 'Battery NS40 Maintenance-Free', 'category' => 'Batteries', 'brand' => 'Motolite', 'unit' => 'piece', 'cost' => 3200.00, 'price' => 3950.00, 'stock' => 3],
            ['id' => 6, 'sku' => 'BRK-0001', 'part_number' => 'BP-1123', 'name' => 'Brake Pads (Front)', 'category' => 'Brakes', 'brand' => 'Bendix', 'unit' => 'set', 'cost' => 950.00, 'price' => 1350.00, 'stock' => 9],
            ['id' => 7, 'sku' => 'TIR-0001', 'part_number' => '185/65R14', 'name' => 'Tire 185/65 R14', 'category' => 'Tires', 'brand' => 'Bridgestone', 'unit' => 'piece', 'cost' => 2900.00, 'price' => 3600.00, 'stock' => 8],
            ['id' => 8, 'sku' => 'ACC-0001', 'part_number' => 'WB-22', 'name' => 'Wiper Blade 22"', 'category' => 'Accessories', 'brand' => 'Bosch', 'unit' => 'piece', 'cost' => 250.00, 'price' => 380.00, 'stock' => 0],
            ['id' => 9, 'sku' => 'OIL-0003', 'part_number' => 'ATF-1L', 'name' => 'ATF Dexron III (1L)', 'category' => 'Engine Oil & Lubricants', 'brand' => 'Caltex', 'unit' => 'bottle', 'cost' => 260.00, 'price' => 340.00, 'stock' => 22],
            ['id' => 10, 'sku' => 'ACC-0002', 'part_number' => 'H4-12V', 'name' => 'Headlight Bulb H4 12V', 'category' => 'Accessories', 'brand' => 'Philips', 'unit' => 'pair', 'cost' => 300.00, 'price' => 450.00, 'stock' => 18],
        ];
    }
}
