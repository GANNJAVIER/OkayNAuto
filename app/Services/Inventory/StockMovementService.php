<?php

namespace App\Services\Inventory;

use App\Enums\CountStatus;
use App\Enums\ItemCondition;
use App\Enums\MovementType;
use App\Enums\ReturnResolution;
use App\Enums\SaleStatus;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierReturnService;
use App\Services\Sales\ReturnService;
use App\Services\Sales\SaleService;
use App\Support\DocumentNumber;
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
    /**
     * The sample history starts here: products' stock on hand is their
     * quantity on this date plus every movement since.
     */
    public const FROM = '2026-12-01';

    public function __construct(
        private ProductService $products,
        private StockCountService $counts,
        private SaleService $sales,
        private ReturnService $returns,
        private PurchaseService $purchasing,
        private SupplierReturnService $supplierReturns,
    ) {}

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
     * Every movement since FROM, newest first, with the product's name, SKU and
     * unit. Inventory owns only its adjustments; every other movement is read
     * from the module that records it, so stock always agrees with them:
     * released sale items (and their return to stock when a cancellation is
     * approved), sellable customer returns and exchanges (Sales), accepted
     * delivery items and supplier returns (Purchasing), and the variances of
     * completed physical counts.
     */
    private function all(): Collection
    {
        $products = $this->products->list()->keyBy('id');
        $rows = collect();
        $add = function (string $date, int $productId, MovementType $type, string $source, string $reference, int $quantity, string $user, ?string $notes = null) use ($rows) {
            if ($date >= self::FROM && $quantity !== 0) {
                $rows->push(compact('date', 'type', 'source', 'reference', 'quantity', 'user', 'notes') + ['product_id' => $productId]);
            }
        };

        foreach ($this->sales->list() as $sale) {
            foreach ($sale->items as $line) {
                $add($sale->date, $line->product_id, MovementType::StockOut, 'Sale', $sale->number, -$line->released, $sale->cashier,
                    $line->pending ? "{$line->pending} pending: not enough stock" : null);
                if ($sale->status === SaleStatus::Cancelled) {
                    $add($sale->cancellation->decided_at, $line->product_id, MovementType::StockIn, 'Sale cancelled', $sale->number, $line->released,
                        $sale->cancellation->decided_by, 'Cancellation approved');
                }
            }
        }

        foreach ($this->returns->list() as $return) {
            foreach ($return->items as $item) {
                if ($item->condition === ItemCondition::Sellable) {
                    $add($return->date, $item->product_id, MovementType::StockIn, 'Sales return', $return->number, $item->quantity, $return->processed_by, 'Sellable: back to stock');
                }
                if ($item->resolution === ReturnResolution::Exchange) {
                    $add($return->date, $item->product_id, MovementType::StockOut, 'Exchange', $return->number, -$item->quantity, $return->processed_by, 'Replacement given');
                }
            }
        }

        foreach ($this->purchasing->deliveries() as $delivery) {
            foreach ($delivery->lines as $line) {
                $add($delivery->date, $line->product_id, MovementType::StockIn, 'Delivery', $delivery->number, $line->accepted, $delivery->received_by,
                    $line->rejected ? "{$line->rejected} rejected: ".mb_strtolower($line->reject_reason->label()) : null);
            }
        }

        foreach ($this->supplierReturns->list() as $return) {
            foreach ($return->lines as $line) {
                $add($return->date, $line->product_id, MovementType::StockOut, 'Supplier return', $return->number, -$line->quantity, $return->returned_by, $return->reason);
            }
        }

        foreach ($this->counts->list()->where('status', CountStatus::Completed) as $count) {
            foreach ($count->lines as $line) {
                $add($count->completed_at, $line->product_id, MovementType::Adjustment, 'Physical count', $count->reference, (int) $line->variance, $count->counted_by, 'Count variance');
            }
        }

        foreach ($this->adjustmentRows() as $row) {
            $add(...$row);
        }

        // Oldest first to number them, then newest first; same-time rows keep their order.
        return SampleData::collect($rows->sortBy('date')->values()->map(fn ($row, $i) => ['id' => $i + 1] + $row)->all())
            ->reverse()
            ->each(function ($m) use ($products) {
                $product = $products[$m->product_id];
                $m->product = $product->name;
                $m->sku = $product->sku;
                $m->unit = $product->unit;
            })
            ->values();
    }

    /**
     * Number for the next manual adjustment, e.g. ADJ-0010.
     */
    public function nextAdjustmentNumber(): string
    {
        $last = collect($this->adjustmentRows())->map(fn ($row) => DocumentNumber::id($row['reference']))->max();

        return DocumentNumber::make('ADJ', $last + 1);
    }

    /**
     * Stock adjustments recorded in Inventory (the only movements it owns).
     *
     * @return array<int, array<string, mixed>>
     */
    private function adjustmentRows(): array
    {
        return [
            ['date' => '2026-12-06 17:10', 'productId' => 8, 'type' => MovementType::Adjustment, 'source' => 'Adjustment', 'reference' => 'ADJ-0008',
                'quantity' => -1, 'user' => 'Store Owner', 'notes' => 'Display unit torn: written off'],
            ['date' => '2026-12-07 08:25', 'productId' => 5, 'type' => MovementType::Adjustment, 'source' => 'Adjustment', 'reference' => 'ADJ-0009',
                'quantity' => -1, 'user' => 'Store Owner', 'notes' => 'Damaged in storage: cracked casing'],
        ];
    }
}
