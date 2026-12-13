<?php

namespace App\Services\Inventory;

use App\Enums\AuditEvent;
use App\Enums\StockStatus;
use App\Services\Admin\AuditLogService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Product categories of the inventory (phase 1: the categories table).
 */
class CategoryService
{
    /**
     * The categories the store started with (CategorySeeder). The list itself is
     * the categories table: names() reads it.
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

    public function __construct(private ProductService $products, private AuditLogService $audit) {}

    /**
     * Category names sorted A to Z, keyed by name (for dropdowns).
     *
     * @return array<string, string>
     */
    public function names(): array
    {
        $names = DB::table('categories')->pluck('name')->all();
        $names = array_combine($names, $names);
        uksort($names, 'strcasecmp');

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
     * Adds a category. The controller has checked that the name is new.
     */
    public function create(string $name): void
    {
        DB::transaction(function () use ($name) {
            DB::table('categories')->insert(['name' => trim($name), 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
            $this->audit->record('Inventory', AuditEvent::Created, 'Added category', trim($name));
        });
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
