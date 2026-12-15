<?php

namespace App\Services\Suppliers;

use App\Enums\AuditEvent;
use App\Services\Admin\AuditLogService;
use App\Services\Inventory\ProductService;
use App\Services\Purchasing\PurchaseService;
use App\Support\Procedure;
use App\Support\SampleData;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What each supplier sells and at what cost: Inventory's products, priced from
 * Purchasing's deliveries (the latest unit cost per supplier and product) or
 * a newer quote. A supplier can also be listed for a product with no cost
 * yet (chosen on the product form); its cost is then unknown (null) until it
 * delivers. Used by the supplier pages, the product page and new purchase
 * orders (which then start at the product's own cost).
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
        $listed = collect($this->listedRows())->keyBy($key);
        $removed = $this->removedRows();

        return $delivered->keys()->merge($quotes->keys())->merge($listed->keys())->unique()
            // A product taken off the list stays off until the supplier delivers it again.
            ->reject(fn (string $k) => isset($removed[$k]) && ! isset($quotes[$k]) && ($delivered[$k]['last_purchased'] ?? '') <= $removed[$k])
            ->map(function (string $k) use ($delivered, $quotes, $listed) {
                $bought = $delivered[$k] ?? null;
                $quote = $quotes[$k] ?? null;
                $useQuote = $quote && (! $bought || $quote['quoted_on'] > $bought['last_purchased']);
                $row = $bought ?? $quote ?? $listed[$k];

                return [
                    'supplier_id' => $row['supplier_id'],
                    'product_id' => $row['product_id'],
                    // Listed on the product form with nothing delivered yet: no cost known.
                    'cost' => $useQuote ? $quote['cost'] : ($bought['cost'] ?? null),
                    'last_purchased' => $bought['last_purchased'] ?? null,
                    'quoted_on' => $useQuote ? $quote['quoted_on'] : null,
                ];
            })
            ->values();
    }

    /**
     * Each product some supplier sells, with every supplier's cost
     * (offers, by supplier name).
     */
    public function costsByProduct(): Collection
    {
        $suppliers = $this->suppliers->profiles()->keyBy('id')->map(fn ($s) => (array) $s);
        $offers = $this->offers();

        return $this->products->list()
            ->map(fn ($p) => (object) ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'category' => $p->category, 'unit' => $p->unit])
            ->map(function (object $product) use ($offers, $suppliers) {
                $product->offers = SampleData::collect($offers->where('product_id', $product->id)
                    ->map(fn ($offer) => [
                        'supplier_id' => $offer['supplier_id'],
                        'supplier' => $suppliers[$offer['supplier_id']]['name'],
                        'supplier_status' => $suppliers[$offer['supplier_id']]['status'],
                        'payment_term' => $suppliers[$offer['supplier_id']]['payment_term'],
                        'cost' => $offer['cost'],
                        'last_purchased' => $offer['last_purchased'],
                        'quoted_on' => $offer['quoted_on'],
                    ])->sortBy('supplier')->values()->all());

                return $product;
            })
            ->filter(fn ($product) => $product->offers->isNotEmpty())
            ->values();
    }

    /**
     * Products a supplier sells, with its cost.
     */
    public function supplierProducts(int $supplierId): Collection
    {
        return $this->costsByProduct()
            ->flatMap(fn ($product) => $product->offers
                ->where('supplier_id', $supplierId)
                ->map(function ($offer) use ($product) {
                    $offer->product_id = $product->id;
                    $offer->product = $product->name;
                    $offer->sku = $product->sku;
                    $offer->category = $product->category;
                    $offer->unit = $product->unit;

                    return $offer;
                }))
            ->values();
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
     * Ids of the suppliers that sell a product (delivered it, quoted it, or were
     * listed for it), for the product form.
     *
     * @return list<int>
     */
    public function productSupplierIds(int $productId): array
    {
        return $this->offers()->where('product_id', $productId)->pluck('supplier_id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    /**
     * Puts a product on a supplier's list with no cost: the owner compares the
     * suppliers' delivered costs on the product page instead of typing one per
     * supplier. A product already on the list is left as it is.
     */
    public function addProduct(int $supplierId, int $productId): void
    {
        DB::transaction(function () use ($supplierId, $productId) {
            Procedure::call('supplier_product_link', ['actor' => auth()->id(), 'supplier_id' => $supplierId, 'product_id' => $productId], 'suppliers');
            $this->audit->record('Suppliers', AuditEvent::Created, 'Added product to supplier', $this->code($supplierId),
                $this->productName($productId).' from '.$this->supplierName($supplierId));
        });
    }

    /**
     * The suppliers chosen on the product form: new ones are added, the ones
     * no longer chosen are taken off (their past orders and deliveries stay).
     *
     * @param  list<int>  $supplierIds
     * @return array{added: list<string>, removed: list<string>} supplier names, for the audit entry
     */
    public function setProductSuppliers(int $productId, array $supplierIds): array
    {
        $current = $this->productSupplierIds($productId);
        $wanted = array_values(array_unique(array_map('intval', $supplierIds)));
        $added = array_values(array_diff($wanted, $current));
        $removed = array_values(array_diff($current, $wanted));

        DB::transaction(function () use ($productId, $added, $removed) {
            foreach ($added as $supplierId) {
                $this->addProduct($supplierId, $productId);
            }
            foreach ($removed as $supplierId) {
                $this->removeProduct($supplierId, $productId);
            }
        });

        return [
            'added' => array_map(fn ($id) => $this->supplierName($id), $added),
            'removed' => array_map(fn ($id) => $this->supplierName($id), $removed),
        ];
    }

    /**
     * Takes a product off a supplier's list. Nothing is deleted: the row is marked
     * removed, past orders keep it, and a later delivery from that supplier lists it again.
     */
    public function removeProduct(int $supplierId, int $productId): void
    {
        DB::transaction(function () use ($supplierId, $productId) {
            Procedure::call('supplier_product_remove', ['actor' => auth()->id(), 'supplier_id' => $supplierId, 'product_id' => $productId]);
            $this->audit->record('Suppliers', AuditEvent::Voided, 'Removed product from supplier', $this->code($supplierId),
                $this->productName($productId).' from '.$this->supplierName($supplierId));
        });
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
     * Products on a supplier's list (supplier_products, not removed), with or
     * without a quote: the product form and the supplier's page list them.
     *
     * @return array<int, array{supplier_id: int, product_id: int}>
     */
    private function listedRows(): array
    {
        return DB::table('supplier_products')->whereNull('removed_at')->get(['supplier_id', 'product_id'])
            ->map(fn ($row) => ['supplier_id' => (int) $row->supplier_id, 'product_id' => (int) $row->product_id])->all();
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
