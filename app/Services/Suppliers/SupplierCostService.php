<?php

namespace App\Services\Suppliers;

use App\Enums\SupplierStatus;
use App\Services\Inventory\ProductService;
use App\Services\Purchasing\PurchaseService;
use App\Support\SampleData;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * What each supplier sells and at what cost: Inventory's products, priced from
 * Purchasing's deliveries (the latest unit cost per supplier and product) or
 * a newer quote. Used by the supplier pages, Price Comparison and new
 * purchase orders.
 *
 * It reads both Suppliers and Purchasing, so neither of those depends on the
 * other in both directions: Inventory → Suppliers → Purchasing → this.
 */
class SupplierCostService
{
    public function __construct(
        private SupplierService $suppliers,
        private PurchaseService $purchasing,
        private ProductService $products,
    ) {}

    /**
     * What each supplier sells and its cost, one row per supplier and product:
     * the unit cost on its latest delivery (from Purchasing), or its latest
     * quote when that is newer or nothing was delivered yet.
     */
    public function offers(): Collection
    {
        $key = fn (array $row) => $row['supplier_id'].'-'.$row['product_id'];

        // Deliveries come newest first, so the first line per supplier and product is the latest.
        $delivered = $this->purchasing->deliveries()
            ->flatMap(fn ($d) => $d->lines->map(fn ($line) => [
                'supplier_id' => $d->supplier_id, 'product_id' => $line->product_id,
                'cost' => (float) $line->unit_cost, 'last_purchased' => substr($d->date, 0, 10),
            ]))
            ->unique($key)
            ->keyBy($key);
        $quotes = collect($this->quoteRows())->keyBy($key);

        return $delivered->keys()->merge($quotes->keys())->unique()
            ->map(function (string $k) use ($delivered, $quotes) {
                $bought = $delivered[$k] ?? null;
                $quote = $quotes[$k] ?? null;
                $useQuote = $quote && (! $bought || $quote['quoted_on'] > $bought['last_purchased']);

                return [
                    'supplier_id' => ($bought ?? $quote)['supplier_id'],
                    'product_id' => ($bought ?? $quote)['product_id'],
                    'cost' => $useQuote ? $quote['cost'] : $bought['cost'],
                    'last_purchased' => $bought['last_purchased'] ?? null,
                    'quoted_on' => $useQuote ? $quote['quoted_on'] : null,
                ];
            })
            ->values();
    }

    /**
     * Each product with every supplier's cost, cheapest first.
     * "Lowest" is the cheapest cost among active suppliers, since an inactive
     * supplier cannot be ordered from (all suppliers if none is active).
     *
     * @param  array{q?: ?string, category?: ?string}  $filters
     */
    public function priceComparison(array $filters = []): Collection
    {
        $suppliers = $this->suppliers->profiles()->keyBy('id')->map(fn ($s) => (array) $s);
        $offers = $this->offers();

        return $this->products->list()
            ->map(fn ($p) => (object) ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'category' => $p->category, 'unit' => $p->unit])
            ->map(function (object $product) use ($offers, $suppliers) {
                $productOffers = $offers->where('product_id', $product->id)->sortBy('cost')->values();
                $orderable = $productOffers->filter(fn ($offer) => $suppliers[$offer['supplier_id']]['status'] === SupplierStatus::Active);
                $lowest = ($orderable->isNotEmpty() ? $orderable : $productOffers)->min('cost');

                $product->offers = SampleData::collect($productOffers->map(fn ($offer) => [
                    'supplier_id' => $offer['supplier_id'],
                    'supplier' => $suppliers[$offer['supplier_id']]['name'],
                    'supplier_status' => $suppliers[$offer['supplier_id']]['status'],
                    'payment_term' => $suppliers[$offer['supplier_id']]['payment_term'],
                    'cost' => $offer['cost'],
                    'last_purchased' => $offer['last_purchased'],
                    'quoted_on' => $offer['quoted_on'],
                    'is_lowest' => $offer['cost'] == $lowest && ($orderable->isEmpty() || $orderable->contains('supplier_id', $offer['supplier_id'])),
                    'difference' => $offer['cost'] - $lowest,
                ])->all());
                $product->lowest = $lowest;
                $product->highest = $productOffers->max('cost');

                return $product;
            })
            ->filter(fn ($product) => $product->offers->isNotEmpty())
            ->when($filters['q'] ?? null, fn ($rows, $q) => $rows->filter(fn ($p) => $this->matches($q, [
                $p->name, $p->sku, ...$p->offers->pluck('supplier'),
            ])))
            ->when($filters['category'] ?? null, fn ($rows, $category) => $rows->where('category', $category))
            ->values();
    }

    /**
     * Products a supplier sells, with how its cost compares to other suppliers.
     */
    public function supplierProducts(int $supplierId): Collection
    {
        return $this->priceComparison()
            ->flatMap(fn ($product) => $product->offers
                ->where('supplier_id', $supplierId)
                ->map(function ($offer) use ($product) {
                    $offer->product_id = $product->id;
                    $offer->product = $product->name;
                    $offer->sku = $product->sku;
                    $offer->category = $product->category;
                    $offer->unit = $product->unit;
                    $offer->supplier_count = $product->offers->count();

                    return $offer;
                }))
            ->values();
    }

    /**
     * Inventory categories of the products some supplier sells.
     *
     * @return array<int, string>
     */
    public function categories(): array
    {
        return $this->priceComparison()->pluck('category')->unique()->sort()->values()->all();
    }

    /**
     * Number of products each supplier sells.
     *
     * @return array<int, int> supplier id => count
     */
    public function productCounts(): array
    {
        return $this->offers()->countBy('supplier_id')->all();
    }

    /**
     * Each supplier's cost per product, so a new order starts at that
     * supplier's cost.
     *
     * @return array<int, array<int, float>> supplier id => [product id => cost]
     */
    public function costsBySupplier(): array
    {
        return $this->offers()
            ->groupBy('supplier_id')
            ->map(fn ($offers) => $offers->pluck('cost', 'product_id')->all())
            ->all();
    }

    /**
     * Case-insensitive "contains" search over several fields.
     *
     * @param  iterable<int, ?string>  $fields
     */
    private function matches(string $query, iterable $fields): bool
    {
        foreach ($fields as $field) {
            if ($field !== null && Str::contains($field, trim($query), ignoreCase: true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Price quotes for products a supplier sells but has not delivered yet
     * (or quoted again since its last delivery). Products are Inventory's.
     * Everything a supplier has delivered is taken from Purchasing instead.
     *
     * @return array<int, array<string, mixed>>
     */
    private function quoteRows(): array
    {
        return [
            ['supplier_id' => 1, 'product_id' => 1, 'cost' => 232.00, 'quoted_on' => '2026-12-02'],
            ['supplier_id' => 2, 'product_id' => 8, 'cost' => 280.00, 'quoted_on' => '2026-12-06'],
            ['supplier_id' => 3, 'product_id' => 9, 'cost' => 600.00, 'quoted_on' => '2026-11-26'],
            ['supplier_id' => 5, 'product_id' => 8, 'cost' => 255.00, 'quoted_on' => '2026-07-18'],
        ];
    }
}
