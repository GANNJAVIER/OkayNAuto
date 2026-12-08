<?php

namespace App\Services\Inventory;

use App\Enums\MovementType;
use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Every change to a product's quantity on hand: deliveries, sales, returns,
 * adjustments and physical-count corrections.
 *
 * Frontend-first: every method returns sample data. In the backend phase,
 * replace each method body with an Eloquent query and keep the method names
 * and returned shapes, so the views do not change.
 */
class StockMovementService
{
    public function __construct(private ProductService $products) {}

    /**
     * Movements matching the list filters, newest first.
     *
     * @param  array{q?: ?string, type?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function list(array $filters = []): Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $type = MovementType::tryFrom($filters['type'] ?? '');
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        return $this->all()
            ->when($search !== '', fn ($movements) => $movements->filter(
                fn ($m) => str_contains(mb_strtolower("{$m->sku} {$m->product} {$m->reference}"), $search)
            ))
            ->when($type, fn ($movements) => $movements->where('type', $type))
            ->when($from, fn ($movements) => $movements->filter(fn ($m) => substr($m->date, 0, 10) >= $from))
            ->when($to, fn ($movements) => $movements->filter(fn ($m) => substr($m->date, 0, 10) <= $to))
            ->values();
    }

    /**
     * Totals for the stat cards, worked out from the given movements.
     *
     * @return array<string, int>
     */
    public function summary(Collection $movements): array
    {
        return [
            'in' => $movements->where('type', MovementType::StockIn)->sum('quantity'),
            'out' => abs($movements->where('type', MovementType::StockOut)->sum('quantity')),
            'adjustments' => $movements->where('type', MovementType::Adjustment)->count(),
        ];
    }

    /**
     * Latest movements of one product, newest first.
     */
    public function forProduct(int $productId, int $limit = 5): Collection
    {
        return $this->all()->where('product_id', $productId)->take($limit)->values();
    }

    /**
     * Every movement, newest first, with the product's name, SKU and unit.
     */
    private function all(): Collection
    {
        $products = $this->products->list()->keyBy('id');

        return SampleData::collect([
            ['id' => 16, 'date' => '2026-12-07 15:20', 'product_id' => 1, 'type' => MovementType::StockOut, 'source' => 'Sale', 'reference' => 'SR-0148', 'quantity' => -2, 'user' => 'Ana Reyes', 'notes' => null],
            ['id' => 15, 'date' => '2026-12-07 14:05', 'product_id' => 3, 'type' => MovementType::StockOut, 'source' => 'Sale', 'reference' => 'SR-0147', 'quantity' => -2, 'user' => 'Ana Reyes', 'notes' => null],
            ['id' => 14, 'date' => '2026-12-07 11:47', 'product_id' => 8, 'type' => MovementType::StockOut, 'source' => 'Sale', 'reference' => 'SR-0146', 'quantity' => -1, 'user' => 'Ana Reyes', 'notes' => null],
            ['id' => 13, 'date' => '2026-12-07 09:30', 'product_id' => 5, 'type' => MovementType::Adjustment, 'source' => 'Adjustment', 'reference' => 'ADJ-0009', 'quantity' => -1, 'user' => 'Store Owner', 'notes' => 'Damaged in storage: cracked casing'],
            ['id' => 12, 'date' => '2026-12-06 16:10', 'product_id' => 2, 'type' => MovementType::StockIn, 'source' => 'Sales return', 'reference' => 'RT-0012', 'quantity' => 1, 'user' => 'Ana Reyes', 'notes' => 'Unopened, returned by customer'],
            ['id' => 11, 'date' => '2026-12-06 10:15', 'product_id' => 3, 'type' => MovementType::StockIn, 'source' => 'Delivery', 'reference' => 'DR-0031', 'quantity' => 12, 'user' => 'Jun Dela Cruz', 'notes' => null],
            ['id' => 10, 'date' => '2026-12-06 10:15', 'product_id' => 6, 'type' => MovementType::StockIn, 'source' => 'Delivery', 'reference' => 'DR-0031', 'quantity' => 10, 'user' => 'Jun Dela Cruz', 'notes' => null],
            ['id' => 9, 'date' => '2026-12-05 16:40', 'product_id' => 3, 'type' => MovementType::StockOut, 'source' => 'Sale', 'reference' => 'SR-0139', 'quantity' => -4, 'user' => 'Ana Reyes', 'notes' => null],
            ['id' => 8, 'date' => '2026-12-05 13:25', 'product_id' => 4, 'type' => MovementType::StockOut, 'source' => 'Supplier return', 'reference' => 'SRN-0004', 'quantity' => -1, 'user' => 'Jun Dela Cruz', 'notes' => 'Wrong size delivered'],
            ['id' => 7, 'date' => '2026-12-04 09:00', 'product_id' => 7, 'type' => MovementType::StockIn, 'source' => 'Delivery', 'reference' => 'DR-0030', 'quantity' => 20, 'user' => 'Jun Dela Cruz', 'notes' => null],
            ['id' => 6, 'date' => '2026-12-03 17:30', 'product_id' => 3, 'type' => MovementType::Adjustment, 'source' => 'Physical count', 'reference' => 'PC-0012', 'quantity' => -1, 'user' => 'Store Owner', 'notes' => 'Count variance'],
            ['id' => 5, 'date' => '2026-12-03 17:30', 'product_id' => 10, 'type' => MovementType::Adjustment, 'source' => 'Physical count', 'reference' => 'PC-0012', 'quantity' => 2, 'user' => 'Store Owner', 'notes' => 'Count variance'],
            ['id' => 4, 'date' => '2026-12-03 17:30', 'product_id' => 8, 'type' => MovementType::Adjustment, 'source' => 'Physical count', 'reference' => 'PC-0012', 'quantity' => -1, 'user' => 'Store Owner', 'notes' => 'Count variance'],
            ['id' => 3, 'date' => '2026-12-02 11:10', 'product_id' => 9, 'type' => MovementType::StockOut, 'source' => 'Sale', 'reference' => 'SR-0131', 'quantity' => -2, 'user' => 'Ana Reyes', 'notes' => null],
            ['id' => 2, 'date' => '2026-12-01 11:00', 'product_id' => 3, 'type' => MovementType::StockOut, 'source' => 'Sale', 'reference' => 'SR-0128', 'quantity' => -3, 'user' => 'Ana Reyes', 'notes' => null],
            ['id' => 1, 'date' => '2026-12-01 08:45', 'product_id' => 1, 'type' => MovementType::StockIn, 'source' => 'Delivery', 'reference' => 'DR-0029', 'quantity' => 24, 'user' => 'Jun Dela Cruz', 'notes' => null],
        ])->each(function ($m) use ($products) {
            $product = $products[$m->product_id];
            $m->product = $product->name;
            $m->sku = $product->sku;
            $m->unit = $product->unit;
        });
    }
}
