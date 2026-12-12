<?php

namespace App\Services\Sales;

use App\Enums\ItemCondition;
use App\Enums\PaymentType;
use App\Enums\ReturnResolution;
use App\Support\DocumentNumber;
use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Returns and exchanges of sold items.
 *
 * Frontend-first: the records are sample data. In the backend phase they
 * become the sale_returns and sale_return_items tables; keep the method names
 * and returned shapes.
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
    public function __construct(private SaleService $sales) {}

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
        return self::number($this->all()->max('id') + 1);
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
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        [$sellable, $damaged] = [ItemCondition::Sellable, ItemCondition::Damaged];
        [$refund, $exchange] = [ReturnResolution::Refund, ReturnResolution::Exchange];

        return [
            ['id' => 11, 'date' => '2026-12-02 16:00', 'sale_id' => 140, 'processed_by' => 'Joel Bautista', 'reason' => 'Spark plug cracked when it was installed.',
                'items' => [['product_id' => 7, 'quantity' => 1, 'condition' => $damaged, 'resolution' => $refund]]],
            ['id' => 12, 'date' => '2026-12-06 16:20', 'sale_id' => 146, 'processed_by' => 'Maricel Dela Cruz', 'reason' => "Wrong model for the customer's car. Box unopened.",
                'items' => [['product_id' => 6, 'quantity' => 1, 'condition' => $sellable, 'resolution' => $refund]]],
            ['id' => 13, 'date' => '2026-12-07 13:30', 'sale_id' => 159, 'processed_by' => 'Maricel Dela Cruz', 'reason' => 'Bottle was leaking.',
                'items' => [['product_id' => 1, 'quantity' => 1, 'condition' => $damaged, 'resolution' => $exchange]]],
        ];
    }
}
