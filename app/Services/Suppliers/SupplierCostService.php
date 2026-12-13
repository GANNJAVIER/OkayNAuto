<?php

namespace App\Services\Suppliers;

use App\Enums\AuditEvent;
use App\Enums\SupplierStatus;
use App\Services\Admin\AuditLogService;
use App\Services\Inventory\ProductService;
use App\Services\Purchasing\PurchaseService;
use App\Support\Format;
use App\Support\SampleData;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
        private AuditLogService $audit,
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
        $removed = $this->removedRows();

        return $delivered->keys()->merge($quotes->keys())->unique()
            // A product taken off the list stays off until the supplier delivers it again.
            ->reject(fn (string $k) => isset($removed[$k]) && ! isset($quotes[$k]) && ($delivered[$k]['last_purchased'] ?? '') <= $removed[$k])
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
     * Adds a product to a supplier's list at a quoted cost (today's quote).
     */
    public function addProduct(int $supplierId, int $productId, float $cost): void
    {
        DB::transaction(function () use ($supplierId, $productId, $cost) {
            $this->saveQuote($supplierId, $productId, $cost);
            $this->audit->record('Suppliers', AuditEvent::Created, 'Added product to supplier', $this->code($supplierId),
                $this->productName($productId).' from '.$this->supplierName($supplierId),
                [['field' => 'Cost', 'old' => null, 'new' => Format::money($cost)]]);
        });
    }

    /**
     * A new cost from the supplier (a quote dated today). It is the supplier's cost
     * until a later delivery brings another one.
     */
    public function updateCost(int $supplierId, int $productId, float $cost, float $oldCost): void
    {
        DB::transaction(function () use ($supplierId, $productId, $cost, $oldCost) {
            $this->saveQuote($supplierId, $productId, $cost);
            $this->audit->record('Suppliers', AuditEvent::Updated, 'Changed supplier cost', $this->code($supplierId),
                $this->productName($productId).' from '.$this->supplierName($supplierId),
                [['field' => 'Cost', 'old' => Format::money($oldCost), 'new' => Format::money($cost)]]);
        });
    }

    /**
     * Takes a product off a supplier's list. Nothing is deleted: the row is marked
     * removed, past orders keep it, and a later delivery from that supplier lists it again.
     */
    public function removeProduct(int $supplierId, int $productId): void
    {
        DB::transaction(function () use ($supplierId, $productId) {
            DB::table('supplier_products')->updateOrInsert(
                ['supplier_id' => $supplierId, 'product_id' => $productId],
                ['removed_at' => now(), 'updated_by' => auth()->id(), 'updated_at' => now()],
            );
            $this->audit->record('Suppliers', AuditEvent::Voided, 'Removed product from supplier', $this->code($supplierId),
                $this->productName($productId).' from '.$this->supplierName($supplierId));
        });
    }

    private function saveQuote(int $supplierId, int $productId, float $cost): void
    {
        DB::table('supplier_products')->updateOrInsert(
            ['supplier_id' => $supplierId, 'product_id' => $productId],
            ['quoted_cost' => round($cost, 2), 'quoted_on' => today()->toDateString(), 'removed_at' => null, 'updated_by' => auth()->id(), 'updated_at' => now()],
        );
    }

    private function code(int $supplierId): string
    {
        return $this->suppliers->profiles()->firstWhere('id', $supplierId)->code;
    }

    private function supplierName(int $supplierId): string
    {
        return $this->suppliers->profiles()->firstWhere('id', $supplierId)->name;
    }

    private function productName(int $productId): string
    {
        $product = $this->products->find($productId);

        return "{$product->name} ({$product->sku})";
    }

    /**
     * Price quotes (supplier_products): products a supplier sells but has not
     * delivered yet, or quoted again since its last delivery. Products are
     * Inventory's; everything a supplier has delivered is taken from Purchasing.
     *
     * @return array<int, array<string, mixed>>
     */
    private function quoteRows(): array
    {
        return DB::table('supplier_products')->whereNull('removed_at')->whereNotNull('quoted_cost')->get()
            ->map(fn ($row) => [
                'supplier_id' => (int) $row->supplier_id, 'product_id' => (int) $row->product_id,
                'cost' => (float) $row->quoted_cost, 'quoted_on' => (string) $row->quoted_on,
            ])->all();
    }

    /**
     * When a product was taken off a supplier's list: supplier-product key => date.
     *
     * @return array<string, string>
     */
    private function removedRows(): array
    {
        return DB::table('supplier_products')->whereNotNull('removed_at')->get()
            ->mapWithKeys(fn ($row) => [$row->supplier_id.'-'.$row->product_id => substr((string) $row->removed_at, 0, 10)])->all();
    }
}
