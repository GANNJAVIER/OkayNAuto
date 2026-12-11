<?php

namespace App\Services\Purchasing;

use App\Enums\SupplierReturnStatus;
use App\Services\Inventory\ProductService;
use App\Support\DocumentNumber;
use App\Support\SampleData;
use Illuminate\Support\Collection;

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
 *   them against its invoice (lowers the payable in phase 2).
 */
class SupplierReturnService
{
    public function __construct(private PurchaseService $purchasing, private ProductService $products) {}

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
        return self::number($this->all()->max('id') + 1);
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
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        return [
            ['id' => 3, 'delivery_id' => 27, 'date' => '2026-11-18 10:00', 'returned_by' => 'Ana Reyes', 'resolution' => 'replacement',
                'reason' => 'Cracked insulator on two plugs, found when unpacking for display.', 'replaced_at' => '2026-11-25 14:00',
                'lines' => [['product_id' => 7, 'quantity' => 2]]],
            ['id' => 4, 'delivery_id' => 29, 'date' => '2026-12-04 16:00', 'returned_by' => 'Ana Reyes', 'resolution' => 'replacement',
                'reason' => 'Wrong size delivered.', 'lines' => [['product_id' => 4, 'quantity' => 1]]],
        ];
    }
}
