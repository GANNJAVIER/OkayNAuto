<?php

namespace App\Services\Inventory;

use App\Enums\CountStatus;
use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Physical counts: the quantity the system records against the quantity
 * counted on the shelf, and the variance between them.
 *
 * Frontend-first: every method returns sample data. In the backend phase,
 * replace each method body with an Eloquent query and keep the method names
 * and returned shapes, so the views do not change.
 */
class StockCountService
{
    public function __construct(private ProductService $products) {}

    /**
     * Every count, newest first, with its totals.
     */
    public function list(): Collection
    {
        return $this->all();
    }

    /**
     * Totals for the stat cards on the counts list.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $counts = $this->all();
        $last = $counts->firstWhere('status', CountStatus::Completed);

        return [
            'last_date' => $last?->date,
            'in_progress' => $counts->where('status', CountStatus::InProgress)->count(),
            'last_variance_items' => $last?->variance_items ?? 0,
            'last_variance_value' => $last?->variance_value ?? 0,
        ];
    }

    /**
     * One count with its lines, or a 404.
     */
    public function find(int $id): object
    {
        return $this->all()->firstWhere('id', $id) ?? abort(404);
    }

    /**
     * Products for a new count sheet, with the quantity the system records.
     */
    public function sheet(?string $category = null): Collection
    {
        return $this->products->list(['category' => $category]);
    }

    /**
     * Every count, newest first. Each line gets the product's details and its
     * variance (counted minus recorded); lines not counted yet have none.
     */
    private function all(): Collection
    {
        $products = $this->products->list()->keyBy('id');

        return SampleData::collect([
            ['id' => 13, 'reference' => 'PC-0013', 'date' => '2026-12-07', 'scope' => 'Batteries, Bulbs', 'counted_by' => 'Ana Reyes', 'status' => CountStatus::InProgress, 'started_at' => '2026-12-07 08:40', 'notes' => null, 'lines' => [
                ['product_id' => 5, 'recorded' => 6, 'counted' => 6],
                ['product_id' => 10, 'recorded' => 30, 'counted' => null],
            ]],
            ['id' => 12, 'reference' => 'PC-0012', 'date' => '2026-12-03', 'scope' => 'All products', 'counted_by' => 'Store Owner', 'status' => CountStatus::Completed, 'completed_at' => '2026-12-03 17:30', 'notes' => 'Month-start count', 'lines' => [
                ['product_id' => 1, 'recorded' => 66, 'counted' => 66],
                ['product_id' => 2, 'recorded' => 31, 'counted' => 31],
                ['product_id' => 3, 'recorded' => 10, 'counted' => 9],
                ['product_id' => 4, 'recorded' => 3, 'counted' => 3],
                ['product_id' => 5, 'recorded' => 5, 'counted' => 5],
                ['product_id' => 6, 'recorded' => 16, 'counted' => 16],
                ['product_id' => 7, 'recorded' => 42, 'counted' => 42],
                ['product_id' => 8, 'recorded' => 2, 'counted' => 1],
                ['product_id' => 9, 'recorded' => 7, 'counted' => 7],
                ['product_id' => 10, 'recorded' => 32, 'counted' => 34],
            ]],
            ['id' => 11, 'reference' => 'PC-0011', 'date' => '2026-11-26', 'scope' => 'Oil Filters, Air Filters', 'counted_by' => 'Ana Reyes', 'status' => CountStatus::Completed, 'completed_at' => '2026-11-26 16:00', 'notes' => null, 'lines' => [
                ['product_id' => 3, 'recorded' => 21, 'counted' => 21],
                ['product_id' => 6, 'recorded' => 18, 'counted' => 18],
            ]],
        ])->each(function ($count) use ($products) {
            $count->completed_at ??= null;
            $count->started_at ??= null;
            $count->lines->each(function ($line) use ($products) {
                $product = $products[$line->product_id];
                $line->sku = $product->sku;
                $line->product = $product->name;
                $line->unit = $product->unit;
                $line->cost = $product->cost;
                $line->variance = $line->counted === null ? null : $line->counted - $line->recorded;
                $line->variance_value = ($line->variance ?? 0) * $line->cost;
            });

            $count->items = $count->lines->count();
            $count->counted_items = $count->lines->whereNotNull('counted')->count();
            $count->variance_items = $count->lines->filter(fn ($line) => $line->variance)->count();
            $count->variance_value = $count->lines->sum('variance_value');
        });
    }
}
