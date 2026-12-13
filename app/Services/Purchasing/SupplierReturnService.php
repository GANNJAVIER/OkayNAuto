<?php

namespace App\Services\Purchasing;

use App\Enums\AuditEvent;
use App\Enums\MovementType;
use App\Enums\SupplierReturnStatus;
use App\Services\Admin\AuditLogService;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockLedger;
use App\Services\Suppliers\SupplierService;
use App\Support\DocumentNumber;
use App\Support\Format;
use App\Support\SampleData;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Supplier returns: stocked items sent back to the supplier after they were
 * accepted (faults found later). Items refused at receiving are rejected on
 * the delivery instead and never become a return.
 *
 * Rules (docs/CONVENTIONS.md, section 14):
 * - A return starts from a delivery; only accepted items not yet returned,
 *   and no more than is in stock, can go back. A reason is required.
 * - The items leave stock now (stock-out, source "Supplier return").
 * - The supplier either replaces them (stock-in when they arrive) or credits
 *   them against its invoice: the credit lowers that invoice's balance in
 *   Accounts Payable, and cannot be more than is still owed on it.
 */
class SupplierReturnService
{
    public function __construct(
        private PurchaseService $purchasing,
        private ProductService $products,
        private SupplierService $suppliers,
        private AuditLogService $audit,
    ) {}

    /**
     * @param  array{q?: ?string, status?: ?string}  $filters
     */
    public function list(array $filters = []): Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $status = SupplierReturnStatus::tryFrom($filters['status'] ?? '');

        return $this->all()
            ->when($search !== '', fn ($rows) => $rows->filter(
                fn ($r) => str_contains(mb_strtolower($r->number.' '.$r->delivery_number.' '.$r->supplier.' '.$r->lines->pluck('name')->implode(' ')), $search)
            ))
            ->when($status, fn ($rows) => $rows->where('status', $status))
            ->values();
    }

    /**
     * @return array<string, int|float>
     */
    public function summary(): array
    {
        $all = $this->all();
        $awaiting = $all->where('status', SupplierReturnStatus::AwaitingReplacement);

        return [
            'count' => $all->count(),
            'awaiting' => $awaiting->count(),
            'awaiting_items' => $awaiting->sum('quantity'),
            'value' => $all->sum('value'),
        ];
    }

    public function find(int $id): ?object
    {
        return $this->all()->firstWhere('id', $id);
    }

    public function forDelivery(int $deliveryId): Collection
    {
        return $this->all()->where('delivery_id', $deliveryId)->values();
    }

    /**
     * Lines of a delivery that can still go back: accepted minus already
     * returned, and no more than is in stock now.
     */
    public function returnableLines(object $delivery): Collection
    {
        $returned = $this->forDelivery($delivery->id)->flatMap(fn ($r) => $r->lines)->groupBy('product_id');
        $stock = $this->products->list()->pluck('stock', 'id');

        return $delivery->lines->map(function ($line) use ($returned, $stock) {
            $line->returned = (int) ($returned[$line->product_id] ?? collect())->sum('quantity');
            $line->stock = (int) $stock[$line->product_id];
            $line->returnable = max(0, min($line->accepted - $line->returned, $line->stock));

            return $line;
        })->values();
    }

    public function nextNumber(): string
    {
        return DocumentNumber::peek('SRN');
    }

    /**
     * Sends stocked items of a delivery back to the supplier. The products are
     * locked, so what can go back is checked against the stock at that moment.
     *
     * @param  array<int|string, int|string|null>  $items  product id => quantity
     */
    public function create(int $deliveryId, array $items, string $resolution, string $reason): object
    {
        $id = DB::transaction(function () use ($deliveryId, $items, $resolution, $reason) {
            $items = collect($items)->map(fn ($q) => (int) $q)->filter(fn ($q) => $q > 0);
            StockLedger::lock($items->keys()->map(fn ($k) => (int) $k)->all());
            $this->products->refresh();
            $delivery = $this->purchasing->findDelivery($deliveryId) ?? abort(404);
            $lines = $this->returnableLines($delivery)->keyBy('product_id');

            foreach ($items as $productId => $quantity) {
                $line = $lines[$productId] ?? null;
                if (! $line || $quantity > $line->returnable) {
                    throw ValidationException::withMessages(["items.$productId" => $line
                        ? "At most {$line->returnable} {$line->unit} of {$line->name} can go back (accepted, not yet returned, and in stock)."
                        : 'This product was not accepted on this delivery.']);
                }
            }

            $value = round($items->sum(fn ($q, $productId) => $q * $lines[$productId]->unit_cost), 2);
            if ($resolution === 'credit') {
                $this->suppliers->refresh();
                $owed = $this->suppliers->findPayable($delivery->payable_id)->balance;
                if ($value > $owed) {
                    throw ValidationException::withMessages(['resolution' => 'The credit of '.Format::money($value).' is more than the '.Format::money($owed)
                        ." still owed on invoice {$delivery->invoice}. Ask the supplier for a replacement instead."]);
                }
            }

            $number = DocumentNumber::next('SRN');
            $id = DocumentNumber::id($number);
            DB::table('supplier_returns')->insert([
                'id' => $id, 'delivery_id' => $deliveryId, 'returned_at' => now(), 'returned_by' => auth()->id(),
                'resolution' => $resolution, 'reason' => trim($reason),
            ]);
            foreach ($items as $productId => $quantity) {
                $cost = (float) $lines[$productId]->unit_cost;
                DB::table('supplier_return_lines')->insert([
                    'supplier_return_id' => $id, 'product_id' => (int) $productId, 'quantity' => $quantity, 'unit_cost' => $cost,
                ]);
                StockLedger::post((int) $productId, MovementType::StockOut, 'Supplier return', $number, -$quantity, trim($reason), $cost, "items.$productId");
            }

            $this->audit->record('Purchasing', AuditEvent::Created, 'Supplier return', $number,
                "{$items->sum()} ".str('item')->plural($items->sum())." back to {$delivery->supplier} from {$delivery->number}", [
                    ['field' => 'Value', 'old' => null, 'new' => Format::money($value)],
                    ['field' => 'Resolution', 'old' => null, 'new' => $resolution === 'credit' ? 'Credit on invoice '.$delivery->invoice : 'Replacement'],
                ], trim($reason));

            return $id;
        });
        $this->products->refresh();
        $this->suppliers->refresh();

        return $this->find($id);
    }

    /**
     * The supplier's replacement arrived: the items go back into stock.
     */
    public function markReplaced(int $id): object
    {
        DB::transaction(function () use ($id) {
            DB::table('supplier_returns')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $return = $this->find($id);
            if ($return->status !== SupplierReturnStatus::AwaitingReplacement) {
                throw ValidationException::withMessages(['return' => "{$return->number} is not waiting for a replacement."]);
            }

            DB::table('supplier_returns')->where('id', $id)->update(['replaced_at' => now(), 'replaced_by' => auth()->id()]);
            StockLedger::lock($return->lines->pluck('product_id')->all());
            foreach ($return->lines as $line) {
                StockLedger::post($line->product_id, MovementType::StockIn, 'Supplier replacement', $return->number, $line->quantity,
                    "Replacement from {$return->supplier}", (float) $line->unit_cost);
            }

            $this->audit->record('Purchasing', AuditEvent::Updated, 'Replacement received', $return->number,
                "{$return->quantity} ".str('item')->plural($return->quantity)." from {$return->supplier}", [
                    ['field' => 'Status', 'old' => SupplierReturnStatus::AwaitingReplacement->label(), 'new' => SupplierReturnStatus::Replaced->label()],
                ]);
        });
        $this->products->refresh();

        return $this->find($id);
    }

    public static function number(int $id): string
    {
        return DocumentNumber::make('SRN', $id);
    }

    private function all(): Collection
    {
        $deliveries = $this->purchasing->deliveries()->keyBy('id');

        return SampleData::collect($this->rows())
            ->each(function ($r) use ($deliveries) {
                $delivery = $deliveries[$r->delivery_id];
                $costs = $delivery->lines->keyBy('product_id');

                $r->number = self::number($r->id);
                $r->delivery_number = $delivery->number;
                $r->order_id = $delivery->order_id;
                $r->order_number = $delivery->order_number;
                $r->supplier_id = $delivery->supplier_id;
                $r->supplier = $delivery->supplier;
                $r->invoice = $delivery->invoice;
                $r->replaced_at ??= null;
                $r->lines = $r->lines->map(function ($line) use ($costs) {
                    $delivered = $costs[$line->product_id];
                    $line->sku = $delivered->sku;
                    $line->name = $delivered->name;
                    $line->unit = $delivered->unit;
                    $line->unit_cost = $delivered->unit_cost;
                    $line->total = round($line->quantity * $line->unit_cost, 2);

                    return $line;
                });
                $r->quantity = $r->lines->sum('quantity');
                $r->value = round($r->lines->sum('total'), 2);
                $r->status = match (true) {
                    $r->resolution === 'credit' => SupplierReturnStatus::Credited,
                    $r->replaced_at !== null => SupplierReturnStatus::Replaced,
                    default => SupplierReturnStatus::AwaitingReplacement,
                };
            })
            ->sortByDesc('date')
            ->values();
    }

    /**
     * Supplier returns with their lines, from supplier_returns and
     * supplier_return_lines.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        $names = DB::table('users')->pluck('name', 'id');
        $lines = DB::table('supplier_return_lines')->orderBy('id')->get()->groupBy('supplier_return_id');

        return DB::table('supplier_returns')->orderBy('id')->get()->map(fn ($r) => [
            'id' => (int) $r->id,
            'delivery_id' => (int) $r->delivery_id,
            'date' => substr((string) $r->returned_at, 0, 16),
            'returned_by' => $names[$r->returned_by] ?? 'System',
            'resolution' => $r->resolution,
            'reason' => $r->reason,
            'replaced_at' => $r->replaced_at === null ? null : substr((string) $r->replaced_at, 0, 16),
            'lines' => $lines->get($r->id, collect())->map(fn ($l) => [
                'product_id' => (int) $l->product_id, 'quantity' => (int) $l->quantity,
            ])->values()->all(),
        ])->all();
    }
}
