<?php

namespace App\Services\Inventory;

use App\Enums\StockStatus;
use Illuminate\Support\Collection;

/**
 * Product categories of the inventory.
 *
 * Frontend-first: the list is fixed here. In the backend phase, it becomes the
 * categories table (seeded with these names); keep the method names and
 * returned shapes, so the views do not change.
 */
class CategoryService
{
    /**
     * Every category the store stocks.
     */
    public const NAMES = [
        'Engine Oil',
        'Oil Filters',
        'Air Filters',
        'Cabin Filters',
        'Spark Plugs',
        'Belts',
        'Hoses',
        'Brake Pads',
        'Brake Fluid',
        'Rotors',
        'Batteries',
        'Battery Terminals',
        'Coolant',
        'Transmission Fluid',
        'Power Steering Fluid',
        'Wiper Fluid',
        'Bulbs',
        'Fuses',
        'Wiper Blades',
        'Tires',
        'Wheels',
        'Tire Sealants',
    ];

    public function __construct(private ProductService $products) {}

    /**
     * Category names sorted A to Z, keyed by name (for dropdowns).
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        $names = array_combine(self::NAMES, self::NAMES);
        ksort($names);

        return $names;
    }

    /**
     * Categories A to Z matching the search, each with its product totals.
     */
    public function list(?string $search = null): Collection
    {
        $search = mb_strtolower(trim($search ?? ''));
        $products = $this->products->list()->groupBy('category');

        return collect($this->names())
            ->when($search !== '', fn ($names) => $names->filter(fn ($name) => str_contains(mb_strtolower($name), $search)))
            ->map(function (string $name) use ($products) {
                $items = $products->get($name, collect());

                return (object) [
                    'name' => $name,
                    'products' => $items->count(),
                    'on_hand' => $items->sum('stock'),
                    'stock_value' => $items->sum(fn ($p) => $p->stock * $p->cost),
                    'needs_restock' => $items->whereIn('status', [StockStatus::Low, StockStatus::Out])->count(),
                ];
            })
            ->values();
    }

    /**
     * Totals for the stat cards on the categories list.
     *
     * @return array<string, int>
     */
    public function summary(): array
    {
        $categories = $this->list();

        return [
            'total' => $categories->count(),
            'in_use' => $categories->where('products', '>', 0)->count(),
            'empty' => $categories->where('products', 0)->count(),
            'needs_restock' => $categories->where('needs_restock', '>', 0)->count(),
        ];
    }
}
