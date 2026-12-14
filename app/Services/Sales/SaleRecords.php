<?php

namespace App\Services\Sales;

use App\Enums\PaymentType;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The stored sales: what Sales and Customers & Billing both read.
 *
 * Sales (SaleService) works out lines, totals, pending items and status.
 * Billing (Ledger) reads creditSales() for its receipts, so a credit sale and
 * its receipt can never disagree. This class depends only on the database, so
 * Billing can read it although SaleService reads Billing (credit holds).
 *
 * Tables sales, sale_items and sale_releases (phase 3). With the generated
 * history there are a million sales, so nothing here reads them all: a screen
 * asks the database for the ids it shows (search_sales() and the other stored
 * functions, migration create_read_functions) and only those sales are loaded.
 * Loaded sales are kept for the request (scoped in AppServiceProvider);
 * refresh() after saving.
 */
class SaleRecords
{
    /** @var array<int, array<string, mixed>> loaded sales by id */
    private array $rows = [];

    /** @var array<int, string> user names by id */
    private ?array $names = null;

    /**
     * Credit sales up to the given day, as Billing receipts: number, customer,
     * day, amount (lines less discount, less items refunded on a return: a
     * credit sale's refund is credited to the account) and what was bought. A
     * sale whose cancellation was approved is not owed, so it is not a receipt.
     * Worked out in the database: credit_receipts().
     *
     * @return Collection<int, object>
     */
    public function creditSales(?string $cutoff = null): Collection
    {
        return collect(DB::select('SELECT * FROM credit_receipts(?)', [$cutoff]))->map(fn ($r) => (object) [
            'id' => (int) $r->id,
            'customer_id' => (int) $r->customer_id,
            'reference' => SaleService::number((int) $r->id),
            'date' => $r->sold_on,
            'amount' => (float) $r->amount,
            'description' => $r->description,
        ]);
    }

    /**
     * The given sales, as stored, in the order of the ids given: lines with the
     * price and cost of the moment of the sale and how many were handed over,
     * later hand-overs of pending items, the discount and its approval, and the
     * cancellation. Ids that are not sales are left out.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array<string, mixed>>
     */
    public function rows(array $ids): array
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $missing = array_values(array_diff($ids, array_keys($this->rows)));

        foreach (array_chunk($missing, 1000) as $chunk) {
            $this->load($chunk);
        }

        return array_values(array_filter(array_map(fn ($id) => $this->rows[$id] ?? null, $ids)));
    }

    /**
     * Forget what was read, after a sale, release, cancellation or return is saved.
     */
    public function refresh(): void
    {
        $this->rows = [];
        $this->names = null;
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function load(array $ids): void
    {
        $names = $this->names ??= DB::table('users')->pluck('name', 'id')->all();
        $items = DB::table('sale_items')->whereIn('sale_id', $ids)->orderBy('id')->get()->groupBy('sale_id');
        $releases = DB::table('sale_releases')->whereIn('sale_id', $ids)->orderBy('released_at')->orderBy('id')->get()->groupBy('sale_id');
        $time = fn ($value) => $value === null ? null : substr((string) $value, 0, 16);

        foreach (DB::table('sales')->whereIn('id', $ids)->get() as $s) {
            $this->rows[(int) $s->id] = [
                'id' => (int) $s->id,
                'date' => $time($s->sold_at),
                'customer_id' => $s->customer_id === null ? null : (int) $s->customer_id,
                'payment_type' => PaymentType::from($s->payment_type),
                'cashier' => $names[$s->cashier_id] ?? 'System',
                'tendered' => $s->tendered === null ? null : (float) $s->tendered,
                'items' => $items->get($s->id, collect())->map(fn ($l) => [
                    'product_id' => (int) $l->product_id, 'quantity' => (int) $l->quantity, 'unit_price' => (float) $l->unit_price,
                    'unit_cost' => (float) $l->unit_cost, 'released' => (int) $l->released,
                ])->values()->all(),
                'releases' => $releases->get($s->id, collect())->map(fn ($r) => [
                    'product_id' => (int) $r->product_id, 'quantity' => (int) $r->quantity, 'at' => $time($r->released_at), 'by' => $names[$r->released_by] ?? 'System',
                ])->values()->all(),
                'discount' => (float) $s->discount,
                'discount_reason' => $s->discount_reason,
                // Null when a cashier gave it with the owner approving at the counter.
                'discount_approved_by' => $s->discount_approved_by === null ? 'the owner, at the counter' : ($names[$s->discount_approved_by] ?? 'System'),
                'cancellation' => $s->cancel_requested_at === null ? null : [
                    'requested_by' => $names[$s->cancel_requested_by] ?? 'System', 'requested_at' => $time($s->cancel_requested_at), 'reason' => $s->cancel_reason,
                    'decided_by' => $s->cancel_decided_by === null ? null : ($names[$s->cancel_decided_by] ?? 'System'),
                    'decided_at' => $time($s->cancel_decided_at), 'approved' => $s->cancel_approved,
                    'decision_reason' => $s->cancel_decision_reason,
                ],
            ];
        }
    }
}
