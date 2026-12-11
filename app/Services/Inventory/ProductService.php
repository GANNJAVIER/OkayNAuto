<?php

namespace App\Services\Inventory;

use App\Enums\StockStatus;
use App\Support\SampleData;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Products and their stock levels.
 *
 * Frontend-first: every method returns sample data. In the backend phase,
 * replace each method body with an Eloquent query and keep the method names
 * and returned shapes, so the views do not change.
 */
class ProductService
{
    /**
     * Products matching the list filters, sorted by name.
     *
     * @param  array{q?: ?string, category?: ?string, status?: ?string}  $filters
     */
    public function list(array $filters = []): Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $category = $filters['category'] ?? null;
        $status = StockStatus::tryFrom($filters['status'] ?? '');

        return $this->all()
            ->when($search !== '', fn ($products) => $products->filter(
                fn ($p) => str_contains(mb_strtolower("{$p->sku} {$p->name} {$p->brand}"), $search)
            ))
            ->when($category, fn ($products) => $products->where('category', $category))
            ->when($status, fn ($products) => $products->where('status', $status))
            ->sortBy('name')
            ->values();
    }

    /**
     * Totals for the stat cards on the products list.
     *
     * @return array<string, int|float>
     */
    public function summary(): array
    {
        $products = $this->all();

        return [
            'total' => $products->count(),
            'stock_value' => $products->sum(fn ($p) => $p->stock * $p->cost),
            'low' => $products->where('status', StockStatus::Low)->count(),
            'out' => $products->where('status', StockStatus::Out)->count(),
        ];
    }

    /**
     * One product, or a 404. Its movements come from StockMovementService.
     */
    public function find(int $id): object
    {
        return $this->all()->firstWhere('id', $id) ?? abort(404);
    }

    /**
     * Every cost or markup change of a product and the selling price it gave,
     * newest first; the first entry is the current price. A new entry is added
     * whenever the cost changes (product edit or a delivery at a new cost) or
     * the markup changes. Sales already made are not touched: each sale line
     * keeps the price and cost it was sold at (docs/CONVENTIONS.md, section 11).
     */
    public function priceHistory(int $productId): Collection
    {
        $product = $this->find($productId);
        $oldCost = round($product->cost * 0.95);
        $oldMarkup = max(min(config('okaynauto.markup_rates')), $product->markup - 5);

        // Every product but wipers came on DR-0031 at Bayview's new prices; wipers were
        // out of stock, so their cost was updated from the same price list by hand.
        $latest = $productId === 8
            ? ['note' => 'New Bayview price list (Dec 6); none on DR-0031', 'user' => 'Store Owner']
            : ['note' => 'New cost on delivery DR-0031', 'user' => 'Ana Reyes'];

        return SampleData::collect([
            ['date' => '2026-12-06', 'change' => 'Cost changed', 'note' => $latest['note'], 'cost' => $product->cost, 'markup' => $product->markup, 'user' => $latest['user']],
            ['date' => '2026-10-15', 'change' => 'Markup changed', 'note' => null, 'cost' => $oldCost, 'markup' => $product->markup, 'user' => 'Store Owner'],
            ['date' => '2026-08-01', 'change' => 'Product added', 'note' => null, 'cost' => $oldCost, 'markup' => $oldMarkup, 'user' => 'Store Owner'],
        ])->each(fn ($entry) => $entry->price = self::priceFor($entry->cost, $entry->markup));
    }

    /**
     * Markup choices for the product form, keyed by percent ("25" => "25%").
     *
     * @return array<int, string>
     */
    public function markupRates(): array
    {
        $rates = config('okaynauto.markup_rates');

        return array_combine($rates, array_map(fn ($rate) => "{$rate}%", $rates));
    }

    /**
     * Selling prices are rounded to the nearest multiple of this many pesos.
     */
    public const PRICE_ROUNDING = 5;

    /**
     * Selling price: cost plus the markup percent, rounded to the nearest
     * ₱5 (halves go up: 232.50 → 235). Steps: cost × (100 + markup) ÷ 100,
     * to centavos, then to the nearest 5.
     * resources/js/pages/product-form.js mirrors this for the live preview.
     */
    public static function priceFor(float $cost, int $markup): float
    {
        $exact = round($cost * (100 + $markup) / 100, 2);

        return (float) (round($exact / self::PRICE_ROUNDING) * self::PRICE_ROUNDING);
    }

    /**
     * Unit suggestions for the product form and its unit conversions.
     *
     * @var array<int, string>
     */
    public const UNITS = ['piece', 'set', 'pair', 'bottle', 'liter', 'gallon', 'box', 'case', 'pack'];

    /**
     * Every product, with its selling price (cost + markup) and its stock
     * status worked out from the quantity on hand. conversions lists the
     * packs it also comes in, e.g. 1 box = 12 bottles (Inventory checklist:
     * unit conversions); stock is always in the product's own unit.
     */
    private function all(): Collection
    {
        return SampleData::collect([
            ['id' => 1, 'sku' => 'OIL-1040-1L', 'name' => 'Engine Oil 10W-40 (1L)', 'category' => 'Engine Oil', 'brand' => 'Petron', 'unit' => 'bottle', 'cost' => 240.00, 'markup' => 25, 'stock' => 48,
                'conversions' => [['unit' => 'box', 'quantity' => 12]]],
            ['id' => 2, 'sku' => 'ATF-DX3-1L', 'name' => 'ATF Dexron III (1L)', 'category' => 'Transmission Fluid', 'brand' => 'Shell', 'unit' => 'bottle', 'cost' => 265.00, 'markup' => 20, 'stock' => 22,
                'conversions' => [['unit' => 'box', 'quantity' => 12]]],
            ['id' => 3, 'sku' => 'FLT-OIL-01', 'name' => 'Oil Filter', 'category' => 'Oil Filters', 'brand' => 'Denso', 'unit' => 'piece', 'cost' => 180.00, 'markup' => 30, 'stock' => 9],
            ['id' => 4, 'sku' => 'BRK-PAD-FR', 'name' => 'Brake Pads (Front)', 'category' => 'Brake Pads', 'brand' => 'Bendix', 'unit' => 'set', 'cost' => 1050.00, 'markup' => 25, 'stock' => 3],
            ['id' => 5, 'sku' => 'BAT-NS40-MF', 'name' => 'Battery NS40 Maintenance-Free', 'category' => 'Batteries', 'brand' => 'Motolite', 'unit' => 'piece', 'cost' => 3400.00, 'markup' => 20, 'stock' => 6],
            ['id' => 6, 'sku' => 'FLT-AIR-02', 'name' => 'Air Filter', 'category' => 'Air Filters', 'brand' => 'Denso', 'unit' => 'piece', 'cost' => 290.00, 'markup' => 30, 'stock' => 15],
            ['id' => 7, 'sku' => 'SPK-PLG-IR', 'name' => 'Spark Plug (Iridium)', 'category' => 'Spark Plugs', 'brand' => 'NGK', 'unit' => 'piece', 'cost' => 420.00, 'markup' => 30, 'stock' => 30,
                'conversions' => [['unit' => 'box', 'quantity' => 4]]],
            ['id' => 8, 'sku' => 'WPR-BLD-22', 'name' => 'Wiper Blade 22"', 'category' => 'Wiper Blades', 'brand' => 'Bosch', 'unit' => 'piece', 'cost' => 280.00, 'markup' => 30, 'stock' => 0,
                'conversions' => [['unit' => 'box', 'quantity' => 10]]],
            ['id' => 9, 'sku' => 'CLT-GRN-4L', 'name' => 'Coolant Green (4L)', 'category' => 'Coolant', 'brand' => 'Prestone', 'unit' => 'gallon', 'cost' => 610.00, 'markup' => 25, 'stock' => 11,
                'conversions' => [['unit' => 'case', 'quantity' => 4]]],
            ['id' => 10, 'sku' => 'BLB-H4-12V', 'name' => 'Headlight Bulb H4 12V', 'category' => 'Bulbs', 'brand' => 'Philips', 'unit' => 'piece', 'cost' => 160.00, 'markup' => 30, 'stock' => 26,
                'conversions' => [['unit' => 'box', 'quantity' => 10]]],
        ])->each(function ($p) {
            $p->price = self::priceFor($p->cost, $p->markup);
            $p->status = StockStatus::for($p->stock);
            $p->conversions ??= collect();
        });
    }

    /**
     * A quantity of the product's own unit, also told in its largest pack
     * when it holds at least one: 30 → "7 boxes + 2 pieces"; null when the
     * product has no packs or the quantity is smaller than one pack. Stock is
     * always kept in the product's own unit; packs only help counting.
     */
    public static function inPacks(object $product, int $quantity): ?string
    {
        $pack = $product->conversions->sortByDesc('quantity')->first();

        if (! $pack || $quantity < $pack->quantity) {
            return null;
        }

        $packs = intdiv($quantity, $pack->quantity);
        $rest = $quantity % $pack->quantity;

        return $packs.' '.Str::plural($pack->unit, $packs)
            .($rest ? " + {$rest} ".Str::plural($product->unit, $rest) : '');
    }
}
