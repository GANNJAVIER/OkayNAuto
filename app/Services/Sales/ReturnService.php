<?php

namespace App\Services\Sales;

use App\Enums\AuditEvent;
use App\Enums\ItemCondition;
use App\Enums\MovementType;
use App\Enums\PaymentType;
use App\Enums\ReturnResolution;
use App\Enums\SaleStatus;
use App\Services\Admin\AuditLogService;
use App\Services\Inventory\StockLedger;
use App\Support\DocumentNumber;
use App\Support\Format;
use App\Support\SampleData;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Returns and exchanges of sold items.
 *
 * Tables sale_returns and sale_return_items (phase 3); create() saves a
 * return, moves stock through StockLedger and writes the audit trail.
 *
 * Rules (docs/CONVENTIONS.md, section 13):
 * - Only released items can be returned, up to what was not returned yet.
 * - A refund pays back the unit price stored on the original sale line.
 *   For a credit sale it is credited to the customer's account instead of cash.
 * - An exchange gives the same item again, so it needs stock on hand.
 * - Only sellable items go back into stock; damaged ones are set aside.
 */
class ReturnService
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $returns = null;

    public function __construct(private SaleService $sales, private AuditLogService $audit) {}

    /**
     * Returns matching the list filters, newest first.
     *
     * @param  array{q?: ?string, resolution?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function list(array $filters = []): Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $resolution = ReturnResolution::tryFrom($filters['resolution'] ?? '');

        return $this->all()
            ->when($search !== '', fn ($returns) => $returns->filter(
                fn ($r) => str_contains(mb_strtolower("{$r->number} {$r->sale_number} {$r->customer} ".$r->items->pluck('name')->implode(' ')), $search)
            ))
            ->when($resolution, fn ($returns) => $returns->filter(fn ($r) => $r->items->contains('resolution', $resolution)))
            ->when($filters['from'] ?? null, fn ($returns, $from) => $returns->filter(fn ($r) => substr($r->date, 0, 10) >= $from))
            ->when($filters['to'] ?? null, fn ($returns, $to) => $returns->filter(fn ($r) => substr($r->date, 0, 10) <= $to))
            ->values();
    }

    /**
     * Totals for the stat cards on the returns list (this month).
     *
     * @return array<string, int|float>
     */
    public function summary(): array
    {
        $month = substr(SampleData::TODAY, 0, 7);
        $returns = $this->all()->filter(fn ($r) => str_starts_with($r->date, $month));

        return [
            'count' => $returns->count(),
            'refunded' => $returns->sum('refund_total'),
            'restocked' => $returns->sum('restocked'),
            'set_aside' => $returns->sum('set_aside'),
        ];
    }

    public function find(int $id): ?object
    {
        return $this->all()->firstWhere('id', $id);
    }

    /**
     * Returns made against one sale, oldest first.
     */
    public function forSale(int $saleId): Collection
    {
        return $this->all()->where('sale_id', $saleId)->reverse()->values();
    }

    /**
     * The sale's lines with what can still be returned: released items not
     * returned yet. Pending items cannot be returned (they were never handed over).
     */
    public function returnableLines(object $sale): Collection
    {
        $returned = $this->forSale($sale->id)->flatMap->items->groupBy('product_id')->map->sum('quantity');

        return $sale->items->map(function ($line) use ($returned) {
            $line = clone $line;
            $line->returned = (int) $returned->get($line->product_id, 0);
            $line->returnable = max($line->released - $line->returned, 0);

            return $line;
        });
    }

    /**
     * Whether the sale is still inside the return period printed on receipts.
     */
    public function withinPeriod(object $sale): bool
    {
        return SaleService::daysSince($sale) <= (int) config('okaynauto.return_days');
    }

    public function nextNumber(): string
    {
        return DocumentNumber::peek('RT');
    }

    public static function number(int $id): string
    {
        return DocumentNumber::make('RT', $id);
    }

    private function all(): Collection
    {
        return SampleData::collect($this->rows())->each(function ($return) {
            $sale = $this->sales->find($return->sale_id);
            $lines = $sale->items->keyBy('product_id');

            $return->number = self::number($return->id);
            $return->sale_number = $sale->number;
            $return->customer = $sale->customer;
            $return->payment_type = $sale->payment_type;
            $return->items = $return->items->map(function ($item) use ($lines) {
                $line = $lines[$item->product_id];
                $item->sku = $line->sku;
                $item->name = $line->name;
                $item->unit = $line->unit;
                $item->unit_price = $line->unit_price; // the price stored on the sale, not today's
                $item->unit_cost = $line->unit_cost;   // and its cost, for gross profit
                $item->amount = $item->resolution === ReturnResolution::Refund ? round($item->quantity * $item->unit_price, 2) : 0.0;

                return $item;
            });
            $return->refund_total = $return->items->sum('amount');
            $return->refund_method = $sale->payment_type === PaymentType::Credit ? 'Credited to account' : 'Cash';
            $return->restocked = $return->items->filter(fn ($i) => $i->condition->restocks())->sum('quantity');
            $return->set_aside = $return->items->sum('quantity') - $return->restocked;
            $return->exchanged = $return->items->where('resolution', ReturnResolution::Exchange)->sum('quantity');
        })->sortByDesc('date')->values();
    }

    /**
     * Records a return or exchange against a sale. Sellable items go back into
     * stock; an exchange gives the same item again from stock (the product rows
     * are locked, so it can never take stock that is not there). Refunds pay
     * the price stored on the sale line: cash, or credited to the account for
     * a credit sale (SaleRecords::creditSales() takes it off the receipt).
     *
     * @param  array<int, array{quantity: int, condition: string, resolution: string}>  $items  by product id, only the ones coming back
     */
    public function create(int $saleId, array $items, string $reason, bool $ownerApproved): object
    {
        $id = DB::transaction(function () use ($saleId, $items, $reason, $ownerApproved) {
            DB::table('sales')->where('id', $saleId)->lockForUpdate()->first() ?? abort(404, 'Sale not found.');
            $this->sales->refresh();
            $this->returns = null;
            $sale = $this->sales->find($saleId);
            if ($sale->status === SaleStatus::Cancelled) {
                throw ValidationException::withMessages(['items' => "{$sale->number} was cancelled. Nothing can be returned."]);
            }
            if ($sale->status === SaleStatus::CancelRequested) {
                throw ValidationException::withMessages(['items' => "{$sale->number} is waiting for the owner to decide its cancellation."]);
            }
            $late = ! $this->withinPeriod($sale);
            if ($late && ! $ownerApproved) {
                throw ValidationException::withMessages(['owner_approved' => 'This receipt is past the '.config('okaynauto.return_days').'-day return period. The owner must approve the return.']);
            }

            $lines = $this->returnableLines($sale)->keyBy('product_id');
            $picked = collect($items)->map(fn ($i, $productId) => [
                'product_id' => (int) $productId, 'quantity' => (int) $i['quantity'],
                'condition' => ItemCondition::from($i['condition']), 'resolution' => ReturnResolution::from($i['resolution']),
            ])->values();
            foreach ($picked as $i) {
                $line = $lines[$i['product_id']] ?? throw ValidationException::withMessages(['items' => 'That product is not on this receipt.']);
                if ($i['quantity'] > $line->returnable) {
                    throw ValidationException::withMessages(["items.{$i['product_id']}.quantity" => "Only {$line->returnable} can be returned from this line."]);
                }
            }

            $number = DocumentNumber::next('RT');
            $id = DocumentNumber::id($number);
            DB::table('sale_returns')->insert([
                'id' => $id, 'sale_id' => $sale->id, 'returned_at' => now(), 'processed_by' => auth()->id(),
                'reason' => trim($reason), 'owner_approved' => $late && $ownerApproved,
            ]);
            DB::table('sale_return_items')->insert($picked->map(fn ($i) => [
                'sale_return_id' => $id, 'product_id' => $i['product_id'], 'quantity' => $i['quantity'],
                'condition' => $i['condition']->value, 'resolution' => $i['resolution']->value,
            ])->all());

            StockLedger::lock($picked->pluck('product_id')->all());
            foreach ($picked as $i) {
                if ($i['condition']->restocks()) {
                    StockLedger::post($i['product_id'], MovementType::StockIn, 'Sales return', $number, $i['quantity'], 'Sellable: back to stock');
                }
                if ($i['resolution'] === ReturnResolution::Exchange) {
                    StockLedger::post($i['product_id'], MovementType::StockOut, 'Exchange', $number, -$i['quantity'], 'Replacement given', null, "items.{$i['product_id']}.quantity");
                }
            }

            $refund = round($picked->filter(fn ($i) => $i['resolution'] === ReturnResolution::Refund)->sum(fn ($i) => $i['quantity'] * $lines[$i['product_id']]->unit_price), 2);
            $exchanged = $picked->where('resolution', ReturnResolution::Exchange)->sum('quantity');
            $restocked = $picked->filter(fn ($i) => $i['condition']->restocks())->sum('quantity');
            $setAside = $picked->sum('quantity') - $restocked;
            $action = match (true) {
                $refund > 0 && $exchanged > 0 => 'Return and exchange',
                $exchanged > 0 => 'Exchange',
                default => 'Return',
            };
            $this->audit->record('Sales', AuditEvent::Created, $action, $number,
                $picked->map(fn ($i) => "{$i['quantity']} {$lines[$i['product_id']]->name}")->implode(', ')." from {$sale->number}."
                .($refund > 0 ? ' '.Format::money($refund).($sale->payment_type === PaymentType::Credit ? " credited to {$sale->customer}'s account." : ' refunded in cash.') : '')
                .($exchanged ? " {$exchanged} swapped for new from stock." : '')
                .($restocked ? " Sellable: {$restocked} back to stock." : '')
                .($setAside ? " Damaged: {$setAside} set aside." : '')
                .($late ? ' Past the return period: the owner approved it.' : ''),
                [], trim($reason));

            return $id;
        });
        $this->returns = null;
        $this->sales->refresh();

        return $this->find($id);
    }

    /**
     * Returns as stored (tables sale_returns and sale_return_items, phase 3),
     * read once per instance.
     *
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        if ($this->returns !== null) {
            return $this->returns;
        }

        $names = DB::table('users')->pluck('name', 'id');
        $items = DB::table('sale_return_items')->orderBy('id')->get()->groupBy('sale_return_id');

        return $this->returns = DB::table('sale_returns')->orderBy('returned_at')->orderBy('id')->get()->map(fn ($r) => [
            'id' => (int) $r->id,
            'date' => substr((string) $r->returned_at, 0, 16),
            'sale_id' => (int) $r->sale_id,
            'processed_by' => $names[$r->processed_by] ?? 'System',
            'reason' => $r->reason,
            'owner_approved' => (bool) $r->owner_approved,
            'items' => $items->get($r->id, collect())->map(fn ($i) => [
                'product_id' => (int) $i->product_id, 'quantity' => (int) $i->quantity,
                'condition' => ItemCondition::from($i->condition), 'resolution' => ReturnResolution::from($i->resolution),
            ])->values()->all(),
        ])->all();
    }
}
