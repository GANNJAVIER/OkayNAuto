<?php

namespace App\Services\Inventory;

use App\Enums\AuditEvent;
use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Services\Admin\AuditLogService;
use App\Services\Admin\UserService;
use App\Support\DocumentNumber;
use App\Support\Format;
use App\Support\Lock;
use App\Support\Procedure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Products and their stock levels (phase 1: on the database).
 *
 * Reads give plain objects: id, sku, name, category, brand, unit, cost,
 * markup, price (cost + markup), stock, status and conversions (packs). The
 * list is read once per request (the service is scoped) and read again after
 * a save. Stock changes only through StockLedger.
 */
class ProductService
{
    /** Every product, read once per request. */
    private ?Collection $all = null;

    public function __construct(private AuditLogService $audit) {}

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
            'stock_value' => round($products->sum(fn ($p) => $p->stock * $p->cost), 2),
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
     * newest first; the first entry is the current price. Sales already made
     * are not touched: each sale line keeps the price and cost it was sold at
     * (docs/CONVENTIONS.md, section 11).
     */
    public function priceHistory(int $productId): Collection
    {
        $this->find($productId);

        return DB::table('product_prices')->leftJoin('users', 'users.id', '=', 'product_prices.user_id')
            ->where('product_id', $productId)
            ->orderByDesc('product_prices.at')->orderByDesc('product_prices.id')
            ->get(['product_prices.*', 'users.name as user_name'])
            ->map(fn ($row) => (object) [
                'date' => substr((string) $row->at, 0, 10),
                'change' => $row->change,
                'note' => $row->note,
                'cost' => (float) $row->cost,
                'markup' => (int) $row->markup,
                'price' => (float) $row->price,
                'user' => $row->user_name ?? 'System',
            ]);
    }

    /**
     * Adds a product with its packs, its first price entry and, when there is
     * stock on hand, an opening stock movement (ADJ-).
     *
     * @param  array{name: string, sku: string, category: string, brand?: ?string, unit: string, cost: float|string, markup: int|string, stock: int|string, conversions?: array<int, array{unit: string, quantity: int|string}>}  $data
     */
    public function create(array $data): object
    {
        $id = DB::transaction(function () use ($data) {
            $cost = round((float) $data['cost'], 2);
            $markup = (int) $data['markup'];
            $id = Procedure::call('product_add', [
                'actor' => auth()->id(), 'sku' => trim($data['sku']), 'name' => trim($data['name']), 'category_id' => $this->categoryId($data['category']),
                'brand' => $data['brand'] ?? null, 'unit' => trim($data['unit']), 'cost' => $cost, 'markup' => $markup,
                'price' => self::priceFor($cost, $markup), 'conversions' => self::conversions($data['conversions'] ?? []),
                'low_stock_level' => (int) $data['low_stock_level'], 'id' => null,
            ])->p_id;

            $stock = (int) $data['stock'];
            if ($stock > 0) {
                StockLedger::post($id, MovementType::StockIn, 'Opening stock', DocumentNumber::next('ADJ'), $stock, 'Stock on hand when the product was added', $cost, 'stock');
            }

            $this->audit->record('Inventory', AuditEvent::Created, 'Added product', trim($data['sku']), trim($data['name']), [
                ['field' => 'Cost', 'old' => null, 'new' => Format::money($cost)],
                ['field' => 'Markup', 'old' => null, 'new' => "{$markup}%"],
                ['field' => 'Selling price', 'old' => null, 'new' => Format::money(self::priceFor($cost, $markup))],
                ['field' => 'On hand', 'old' => null, 'new' => (string) $stock],
                ['field' => 'Low-stock level', 'old' => null, 'new' => (string) (int) $data['low_stock_level']],
            ]);

            return $id;
        });
        $this->all = null;

        return $this->find($id);
    }

    /**
     * Saves a product's details. A new cost or markup adds a price-history entry;
     * the stock is not changed here (Stock movements, deliveries and counts do that).
     *
     * @param  array{name: string, sku: string, category: string, brand?: ?string, unit: string, cost: float|string, markup: int|string, conversions?: array<int, array{unit: string, quantity: int|string}>}  $data
     */
    public function update(int $id, array $data): void
    {
        DB::transaction(function () use ($id, $data) {
            Lock::row('products', $id) ?? abort(404);
            $old = $this->find($id);
            $cost = round((float) $data['cost'], 2);
            $markup = (int) $data['markup'];
            $packs = fn ($rows) => collect($rows)->map(fn ($c) => '1 '.((array) $c)['unit'].' = '.((array) $c)['quantity'])->implode(', ') ?: null;

            $fields = [
                'Name' => [$old->name, trim($data['name'])],
                'SKU' => [$old->sku, trim($data['sku'])],
                'Category' => [$old->category, $data['category']],
                'Brand' => [$old->brand, $data['brand'] ?? null],
                'Unit' => [$old->unit, trim($data['unit'])],
                'Packs' => [$packs($old->conversions), $packs(array_values($data['conversions'] ?? []))],
                'Cost' => [Format::money($old->cost), Format::money($cost)],
                'Markup' => ["{$old->markup}%", "{$markup}%"],
                'Selling price' => [Format::money($old->price), Format::money(self::priceFor($cost, $markup))],
                'Low-stock level' => [$old->low_stock_level, (int) $data['low_stock_level']],
            ];
            $changes = collect($fields)->filter(fn ($pair) => (string) $pair[0] !== (string) $pair[1])
                ->map(fn ($pair, $field) => ['field' => $field, 'old' => $pair[0], 'new' => $pair[1]])->values()->all();

            $costChanged = $cost != $old->cost;
            $markupChanged = $markup !== $old->markup;
            Procedure::call('product_change', [
                'actor' => auth()->id(), 'id' => $id, 'sku' => trim($data['sku']), 'name' => trim($data['name']),
                'category_id' => $this->categoryId($data['category']), 'brand' => $data['brand'] ?? null, 'unit' => trim($data['unit']),
                'cost' => $cost, 'markup' => $markup, 'price' => self::priceFor($cost, $markup),
                'conversions' => self::conversions($data['conversions'] ?? []),
                'low_stock_level' => (int) $data['low_stock_level'],
                // A new cost or markup adds a price-history entry.
                'price_change' => match (true) {
                    $costChanged && $markupChanged => 'Cost and markup changed',
                    $costChanged => 'Cost changed',
                    $markupChanged => 'Markup changed',
                    default => null,
                },
                'price_note' => 'Edited on the product page',
            ]);

            if ($changes) {
                $this->audit->record('Inventory', AuditEvent::Updated, 'Updated product', trim($data['sku']), trim($data['name']), $changes);
            }
        });
        $this->all = null;
    }

    /**
     * A delivery at a new cost: the product's cost becomes the delivered cost
     * (markup kept, so the selling price follows) and the price history gets an
     * entry. Call inside the caller's transaction, with the product locked,
     * after the delivery is saved (the procedure checks the delivery's cost).
     *
     * @return float the old cost
     */
    public function changeCost(int $id, float $cost, string $note, int $deliveryId): float
    {
        $row = DB::table('products')->where('id', $id)->first(['cost', 'markup']) ?? abort(404);
        $cost = round($cost, 2);
        $old = (float) Procedure::call('product_delivered_cost', [
            'actor' => auth()->id(), 'delivery_id' => $deliveryId, 'product_id' => $id, 'cost' => $cost,
            'price' => self::priceFor($cost, (int) $row->markup), 'note' => $note, 'old_cost' => null,
        ])->p_old_cost;
        $this->all = null;

        return $old;
    }

    /**
     * Read the products again (after another service changed stock).
     */
    public function refresh(): void
    {
        $this->all = null;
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

    /**
     * Every product, with its selling price (cost + markup), its stock status
     * from the quantity on hand, and the packs it also comes in.
     */
    private function all(): Collection
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $conversions = DB::table('product_conversions')->orderBy('id')->get()->groupBy('product_id');

        return $this->all = DB::table('products')->join('categories', 'categories.id', '=', 'products.category_id')
            ->orderBy('products.id')
            ->get(['products.*', 'categories.name as category'])
            ->map(function ($row) use ($conversions) {
                $cost = (float) $row->cost;
                $markup = (int) $row->markup;
                $stock = (int) $row->stock;
                $level = (int) $row->low_stock_level;

                return (object) [
                    'id' => (int) $row->id, 'sku' => $row->sku, 'name' => $row->name, 'category' => $row->category,
                    'brand' => $row->brand, 'unit' => $row->unit, 'cost' => $cost, 'markup' => $markup, 'stock' => $stock,
                    'low_stock_level' => $level,
                    'price' => self::priceFor($cost, $markup),
                    'status' => StockStatus::for($stock, $level),
                    'conversions' => $conversions->get($row->id, collect())
                        ->map(fn ($c) => (object) ['unit' => $c->unit, 'quantity' => (int) $c->quantity])->values(),
                    'updated_at' => UserService::time($row->updated_at),
                ];
            });
    }

    private function categoryId(string $name): int
    {
        return (int) DB::table('categories')->whereRaw('lower(name) = ?', [mb_strtolower($name)])->value('id');
    }

    /**
     * The form's packs as the procedures take them, in order.
     *
     * @param  array<int, array{unit: string, quantity: int|string}>  $rows
     * @return array<int, array{unit: string, quantity: int}>
     */
    private static function conversions(array $rows): array
    {
        return array_map(fn ($row) => ['unit' => trim($row['unit']), 'quantity' => (int) $row['quantity']], array_values($rows));
    }
}
