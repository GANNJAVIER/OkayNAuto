<?php

namespace App\Services\Sales;

use App\Enums\PaymentType;
use App\Enums\ReturnResolution;
use App\Services\Inventory\ProductService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The stored sales: one list that Sales and Customers & Billing both read.
 *
 * Sales (SaleService) works out lines, totals, pending items and status.
 * Billing (Ledger) reads creditSales() for its receipts, so a credit sale and
 * its receipt can never disagree. This class depends only on Inventory, so
 * Billing can read it although SaleService reads Billing (credit holds).
 *
 * Tables sales, sale_items and sale_releases (phase 3). Rows are read once per
 * request (scoped in AppServiceProvider); refresh() after saving.
 */
class SaleRecords
{
    /** @var array<int, array<string, mixed>>|null */
    private ?array $rows = null;

    public function __construct(private ProductService $products) {}

    /**
     * Credit sales up to the given day, as Billing receipts: number, customer,
     * day, amount (lines less discount, less items refunded on a return: a
     * credit sale's refund is credited to the account) and what was bought. A
     * sale whose cancellation was approved is not owed, so it is not a receipt.
     *
     * @return Collection<int, object>
     */
    public function creditSales(?string $cutoff = null): Collection
    {
        $products = $this->products->list()->keyBy('id');
        $refunded = $this->refunds($cutoff);

        return collect($this->rows())
            ->filter(fn ($s) => $s['payment_type'] === PaymentType::Credit)
            ->reject(fn ($s) => ($s['cancellation']['approved'] ?? null) === true)
            ->filter(fn ($s) => $cutoff === null || substr($s['date'], 0, 10) <= $cutoff)
            ->map(fn ($s) => (object) [
                'id' => $s['id'],
                'customer_id' => $s['customer_id'],
                'reference' => SaleService::number($s['id']),
                'date' => substr($s['date'], 0, 10),
                'amount' => round(collect($s['items'])->sum(fn ($l) => $l['quantity'] * $l['unit_price']) - ($s['discount'] ?? 0)
                    - collect($s['items'])->sum(fn ($l) => ($refunded[$s['id']][$l['product_id']] ?? 0) * $l['unit_price']), 2),
                'description' => collect($s['items'])->map(fn ($l) => $products[$l['product_id']]->name.' ×'.$l['quantity'])->implode(', '),
            ])
            ->values();
    }

    /**
     * Every sale, oldest first, as stored: lines with the price and cost of the
     * moment of the sale and how many were handed over, later hand-overs of
     * pending items, the discount and its approval, and the cancellation.
     *
     * @return array<int, array<string, mixed>>
     */
    public function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $names = DB::table('users')->pluck('name', 'id');
        $items = DB::table('sale_items')->orderBy('id')->get()->groupBy('sale_id');
        $releases = DB::table('sale_releases')->orderBy('released_at')->orderBy('id')->get()->groupBy('sale_id');
        $time = fn ($value) => $value === null ? null : substr((string) $value, 0, 16);

        return $this->rows = DB::table('sales')->orderBy('sold_at')->orderBy('id')->get()->map(fn ($s) => [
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
        ])->all();
    }

    /**
     * Forget what was read, after a sale, release, cancellation or return is saved.
     */
    public function refresh(): void
    {
        $this->rows = null;
    }

    /**
     * Items refunded on returns, by sale and product, up to the given day.
     *
     * @return array<int, array<int, int>>
     */
    private function refunds(?string $cutoff): array
    {
        return DB::table('sale_return_items as i')
            ->join('sale_returns as r', 'r.id', '=', 'i.sale_return_id')
            ->where('i.resolution', ReturnResolution::Refund->value)
            ->when($cutoff, fn ($q, $day) => $q->whereRaw('r.returned_at::date <= ?', [$day]))
            ->groupBy('r.sale_id', 'i.product_id')
            ->selectRaw('r.sale_id, i.product_id, SUM(i.quantity) AS quantity')
            ->get()
            ->reduce(function (array $carry, $row) {
                $carry[(int) $row->sale_id][(int) $row->product_id] = (int) $row->quantity;

                return $carry;
            }, []);
    }
}
