<?php

namespace App\Services\Inventory;

use App\Enums\AuditEvent;
use App\Enums\MovementType;
use App\Services\Admin\AuditLogService;
use App\Support\DocumentNumber;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Every change to a product's quantity on hand: the stock ledger
 * (stock_movements, phase 1). Rows are added by StockLedger: here for stock
 * adjustments, by ProductService for opening stock, by StockCountService for
 * count variances, and by Purchasing (phase 2) and Sales (phase 3) for theirs.
 * The seeded sales, deliveries and returns since FROM are copied into the
 * ledger by StockMovementSeeder.
 */
class StockMovementService
{
    /**
     * The sample history starts here: products' stock on hand is their
     * quantity on this date plus every movement since.
     */
    public const FROM = '2026-12-01';

    public function __construct(private ProductService $products, private AuditLogService $audit) {}

    /**
     * Movements matching the list filters, newest first.
     *
     * @param  array{q?: ?string, type?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function list(array $filters = []): Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $like = '%'.addcslashes($search, '\\%_').'%';
        $type = MovementType::tryFrom($filters['type'] ?? '');

        return $this->query()
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereRaw('lower(products.sku) like ?', [$like])
                ->orWhereRaw('lower(products.name) like ?', [$like])
                ->orWhereRaw('lower(stock_movements.reference) like ?', [$like])))
            ->when($type, fn ($q) => $q->where('stock_movements.type', $type->value))
            ->when($filters['from'] ?? null, fn ($q, $from) => $q->whereDate('stock_movements.at', '>=', $from))
            ->when($filters['to'] ?? null, fn ($q, $to) => $q->whereDate('stock_movements.at', '<=', $to))
            ->get()->map(fn ($row) => $this->movement($row));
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
        return $this->query()->where('stock_movements.product_id', $productId)->limit($limit)->get()
            ->map(fn ($row) => $this->movement($row));
    }

    /**
     * Number for the next manual adjustment, e.g. ADJ-0010 (shown on the form;
     * the number is taken when it is saved).
     */
    public function nextAdjustmentNumber(): string
    {
        return DocumentNumber::peek('ADJ');
    }

    /**
     * Records a stock adjustment (damaged, lost or found items): a quantity to add
     * (positive) or remove (negative), never taking stock below zero.
     *
     * @return array{reference: string, before: int, after: int}
     */
    public function adjust(int $productId, int $quantity, string $reason): array
    {
        $result = DB::transaction(function () use ($productId, $quantity, $reason) {
            $product = $this->products->find($productId);
            $reference = DocumentNumber::next('ADJ');
            $stock = StockLedger::post($productId, MovementType::Adjustment, 'Adjustment', $reference, $quantity, $reason);

            $this->audit->record('Inventory', AuditEvent::Updated, 'Stock adjustment', $reference, $product->name,
                [['field' => 'On hand', 'old' => (string) $stock['before'], 'new' => (string) $stock['after']]], $reason);

            return ['reference' => $reference] + $stock;
        });
        $this->products->refresh();

        return $result;
    }

    private function query(): Builder
    {
        return DB::table('stock_movements')
            ->join('products', 'products.id', '=', 'stock_movements.product_id')
            ->leftJoin('users', 'users.id', '=', 'stock_movements.user_id')
            ->orderByDesc('stock_movements.at')->orderByDesc('stock_movements.id')
            ->select('stock_movements.*', 'products.name as product', 'products.sku', 'products.unit', 'users.name as user');
    }

    private function movement(object $row): object
    {
        return (object) [
            'id' => (int) $row->id,
            'date' => substr((string) $row->at, 0, 16),
            'type' => MovementType::from($row->type),
            'source' => $row->source,
            'reference' => $row->reference,
            'quantity' => (int) $row->quantity,
            'unit_cost' => $row->unit_cost === null ? null : (float) $row->unit_cost,
            'user' => $row->user ?? 'System',
            'notes' => $row->notes,
            'product_id' => (int) $row->product_id,
            'product' => $row->product,
            'sku' => $row->sku,
            'unit' => $row->unit,
        ];
    }
}
