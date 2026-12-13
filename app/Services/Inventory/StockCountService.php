<?php

namespace App\Services\Inventory;

use App\Enums\AuditEvent;
use App\Enums\CountStatus;
use App\Enums\MovementType;
use App\Services\Admin\AuditLogService;
use App\Support\DocumentNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Physical counts (phase 1: stock_counts and their lines): the quantity the
 * system records against the quantity counted on the shelf, and the variance
 * between them. Finishing a count posts each variance to the stock ledger.
 */
class StockCountService
{
    public function __construct(private ProductService $products, private AuditLogService $audit) {}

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
        return $this->all($id)->first() ?? abort(404);
    }

    /**
     * Products for a new count sheet, with the quantity the system records.
     */
    public function sheet(?string $category = null): Collection
    {
        return $this->products->list(['category' => $category]);
    }

    /**
     * Saves a count sheet: every product on it, with the stock recorded now and
     * the quantities counted so far. Finishing ("complete") posts each variance
     * to the stock ledger, so the stock becomes what was counted.
     *
     * @param  array<int, int>  $counted  product id => counted quantity
     */
    public function create(?string $category, array $counted, bool $complete, ?string $notes): object
    {
        $id = DB::transaction(function () use ($category, $counted, $complete, $notes) {
            $sheet = $this->sheet($category);
            $stock = StockLedger::lock($sheet->pluck('id')->all());
            $reference = DocumentNumber::next('PC');
            $id = DocumentNumber::id($reference);
            $now = now();

            DB::table('stock_counts')->insert([
                'id' => $id, 'date' => $now->toDateString(), 'scope' => $category ?? 'All products', 'counted_by' => auth()->id(),
                'status' => ($complete ? CountStatus::Completed : CountStatus::InProgress)->value,
                'started_at' => $now, 'completed_at' => $complete ? $now : null, 'notes' => $notes,
            ]);

            $variances = 0;
            foreach ($sheet as $product) {
                $qty = $counted[$product->id] ?? null;
                DB::table('stock_count_lines')->insert([
                    'stock_count_id' => $id, 'product_id' => $product->id, 'recorded' => $stock[$product->id],
                    'counted' => $qty, 'unit_cost' => $product->cost,
                ]);
                if ($complete && $qty !== null && $qty !== $stock[$product->id]) {
                    StockLedger::post($product->id, MovementType::Adjustment, 'Physical count', $reference, $qty - $stock[$product->id], 'Count variance');
                    $variances++;
                }
            }

            $this->audit->record('Inventory', AuditEvent::Created, $complete ? 'Completed physical count' : 'Started physical count', $reference,
                $category ?? 'All products', $complete ? [['field' => 'Products with a variance', 'old' => null, 'new' => (string) $variances]] : [], $notes);

            return $id;
        });
        $this->products->refresh();

        return $this->find($id);
    }

    /**
     * Counts newest first (or the one asked for). Each line has the product's
     * details and its variance (counted minus recorded) at the cost stored on
     * the line; lines not counted yet have none.
     */
    private function all(?int $id = null): Collection
    {
        $counts = DB::table('stock_counts')->join('users', 'users.id', '=', 'stock_counts.counted_by')
            ->when($id, fn ($q) => $q->where('stock_counts.id', $id))
            ->orderByDesc('stock_counts.id')
            ->get(['stock_counts.*', 'users.name as counted_by_name']);
        $lines = DB::table('stock_count_lines')->join('products', 'products.id', '=', 'stock_count_lines.product_id')
            ->whereIn('stock_count_id', $counts->pluck('id'))
            ->orderBy('stock_count_lines.id')
            ->get(['stock_count_lines.*', 'products.sku', 'products.name as product', 'products.unit'])
            ->groupBy('stock_count_id');

        return $counts->map(function ($row) use ($lines) {
            $countLines = $lines->get($row->id, collect())->map(function ($line) {
                $counted = $line->counted === null ? null : (int) $line->counted;
                $variance = $counted === null ? null : $counted - (int) $line->recorded;

                return (object) [
                    'product_id' => (int) $line->product_id, 'recorded' => (int) $line->recorded, 'counted' => $counted,
                    'sku' => $line->sku, 'product' => $line->product, 'unit' => $line->unit, 'cost' => (float) $line->unit_cost,
                    'variance' => $variance, 'variance_value' => round(($variance ?? 0) * (float) $line->unit_cost, 2),
                ];
            })->values();

            return (object) [
                'id' => (int) $row->id,
                'reference' => DocumentNumber::make('PC', (int) $row->id),
                'date' => (string) $row->date,
                'scope' => $row->scope,
                'counted_by' => $row->counted_by_name,
                'status' => CountStatus::from($row->status),
                'started_at' => $row->started_at === null ? null : substr((string) $row->started_at, 0, 16),
                'completed_at' => $row->completed_at === null ? null : substr((string) $row->completed_at, 0, 16),
                'notes' => $row->notes,
                'lines' => $countLines,
                'items' => $countLines->count(),
                'counted_items' => $countLines->whereNotNull('counted')->count(),
                'variance_items' => $countLines->filter(fn ($line) => $line->variance)->count(),
                'variance_value' => round($countLines->sum('variance_value'), 2),
            ];
        });
    }
}
