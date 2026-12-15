<?php

namespace Tests\Feature\Inventory;

use App\Enums\CountStatus;
use App\Services\Admin\AuditLogService;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockCountService;
use App\Services\Inventory\StockMovementService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierReturnService;
use App\Services\Sales\SaleService;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * Stock on hand must add up: each product's quantity on StockMovementService::FROM
 * plus every movement since (sales, returns, deliveries, supplier returns,
 * adjustments, count variances) equals its stock now, and is never negative
 * on the way.
 */
class StockRulesTest extends TestCase
{
    /** @var Collection<int, object> movements, oldest first */
    private Collection $movements;

    protected function setUp(): void
    {
        parent::setUp();
        $this->movements = app(StockMovementService::class)->list()->reverse()->values();
    }

    /**
     * A product's quantity on hand just before the given time.
     */
    private function balanceAt(object $product, string $at): int
    {
        $rows = $this->movements->where('product_id', $product->id);

        return $product->stock - $rows->sum('quantity') + $rows->where('date', '<', $at)->sum('quantity');
    }

    public function test_stock_never_goes_negative(): void
    {
        foreach (app(ProductService::class)->list() as $product) {
            $rows = $this->movements->where('product_id', $product->id);
            $balance = $product->stock - $rows->sum('quantity');
            $this->assertGreaterThanOrEqual(0, $balance, "{$product->name}: opening stock on ".StockMovementService::FROM.' would be negative.');

            foreach ($rows as $m) {
                $balance += $m->quantity;
                $this->assertGreaterThanOrEqual(0, $balance, "{$product->name}: below zero after {$m->reference} on {$m->date}.");
            }
            $this->assertSame($product->stock, $balance);
        }
    }

    public function test_count_sheets_record_the_stock_at_that_time(): void
    {
        $products = app(ProductService::class)->list()->keyBy('id');

        foreach (app(StockCountService::class)->list() as $count) {
            $at = $count->status === CountStatus::Completed ? $count->completed_at : $count->started_at;
            if ($at < StockMovementService::FROM) {
                continue;
            }
            foreach ($count->lines as $line) {
                $this->assertSame($this->balanceAt($products[$line->product_id], $at), $line->recorded,
                    "{$count->reference}: recorded quantity of {$line->product} differs from the stock at {$at}.");
            }
        }
    }

    public function test_items_are_pending_only_when_stock_ran_out(): void
    {
        $products = app(ProductService::class)->list()->keyBy('id');

        foreach (app(SaleService::class)->list(['from' => StockMovementService::FROM]) as $sale) {
            foreach ($sale->items->where('pending', '>', 0) as $line) {
                $this->assertSame($this->balanceAt($products[$line->product_id], $sale->date), $line->released,
                    "{$sale->number}: everything on hand should have been released before leaving items pending.");
            }
        }

        // SR-0167's wipers are owed because none were left; SR-0154's brake pads can be released now.
        $this->assertSame(0, $products[8]->stock);
        $this->assertGreaterThanOrEqual(2, $products[4]->stock);
    }

    public function test_movements_follow_the_modules(): void
    {
        $refs = $this->movements->groupBy('reference')->map->sum('quantity');

        foreach (app(PurchaseService::class)->deliveries(['from' => StockMovementService::FROM]) as $d) {
            $this->assertSame($d->accepted, $refs[$d->number] ?? 0, "{$d->number}: accepted items not all stocked.");
        }
        foreach (app(SupplierReturnService::class)->list() as $r) {
            if ($r->date >= StockMovementService::FROM) {
                $this->assertSame(-$r->quantity, $refs[$r->number] ?? 0);
            }
        }
        foreach (app(SaleService::class)->list(['from' => StockMovementService::FROM]) as $sale) {
            $expected = $sale->status->value === 'cancelled' ? 0 : -$sale->items->sum('released');
            $this->assertSame($expected, $refs[$sale->number] ?? 0, "{$sale->number}: stock out differs from the items released.");
        }

        // Adjustments in the audit trail show the stock before and after.
        foreach (app(AuditLogService::class)->entries(['module' => 'Inventory'])->filter(fn ($e) => str_starts_with($e->reference, 'ADJ-')) as $entry) {
            $m = $this->movements->firstWhere('reference', $entry->reference);
            $product = app(ProductService::class)->find($m->product_id);
            $after = $this->balanceAt($product, $m->date) + $m->quantity;
            $this->assertSame([(string) ($after - $m->quantity), (string) $after], [$entry->changes->first()->old, $entry->changes->first()->new]);
        }
    }
}
