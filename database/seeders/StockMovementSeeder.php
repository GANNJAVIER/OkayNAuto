<?php

namespace Database\Seeders;

use App\Enums\CountStatus;
use App\Enums\ItemCondition;
use App\Enums\MovementType;
use App\Enums\ReturnResolution;
use App\Enums\SaleStatus;
use App\Services\Inventory\StockCountService;
use App\Services\Inventory\StockMovementService;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierReturnService;
use App\Services\Sales\ReturnService;
use App\Services\Sales\SaleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The stock ledger since StockMovementService::FROM (Dec 1), built from the
 * sample records of the modules not yet on the database (sales, returns,
 * deliveries, supplier returns) plus the seeded counts and two adjustments.
 * Products are seeded with their stock now, so the ledger adds up to it
 * (StockRulesTest). When Purchasing (phase 2) and Sales (phase 3) move to the
 * database, their seeders post these rows themselves and this one shrinks.
 */
class StockMovementSeeder extends Seeder
{
    public function run(): void
    {
        $users = DB::table('users')->pluck('id', 'name');
        $costs = DB::table('products')->pluck('cost', 'id');
        $rows = collect();
        $add = function (string $date, int $productId, MovementType $type, string $source, string $reference, int $quantity, string $user, ?string $notes = null, ?float $unitCost = null) use ($rows, $users, $costs) {
            if ($date < StockMovementService::FROM || $quantity === 0) {
                return;
            }
            $rows->push([
                'product_id' => $productId, 'at' => $date, 'type' => $type->value, 'source' => $source, 'reference' => $reference,
                'quantity' => $quantity, 'unit_cost' => $unitCost ?? (float) $costs[$productId], 'notes' => $notes,
                'user_id' => $users[$user] ?? throw new \RuntimeException("No user named $user."),
            ]);
        };

        foreach (app(SaleService::class)->list() as $sale) {
            foreach ($sale->items as $line) {
                $add($sale->date, $line->product_id, MovementType::StockOut, 'Sale', $sale->number, -$line->released, $sale->cashier,
                    $line->pending ? "{$line->pending} pending: not enough stock" : null, isset($line->unit_cost) ? (float) $line->unit_cost : null);
                if ($sale->status === SaleStatus::Cancelled) {
                    $add($sale->cancellation->decided_at, $line->product_id, MovementType::StockIn, 'Sale cancelled', $sale->number, $line->released,
                        $sale->cancellation->decided_by, 'Cancellation approved', isset($line->unit_cost) ? (float) $line->unit_cost : null);
                }
            }
        }

        foreach (app(ReturnService::class)->list() as $return) {
            foreach ($return->items as $item) {
                if ($item->condition === ItemCondition::Sellable) {
                    $add($return->date, $item->product_id, MovementType::StockIn, 'Sales return', $return->number, $item->quantity, $return->processed_by, 'Sellable: back to stock');
                }
                if ($item->resolution === ReturnResolution::Exchange) {
                    $add($return->date, $item->product_id, MovementType::StockOut, 'Exchange', $return->number, -$item->quantity, $return->processed_by, 'Replacement given');
                }
            }
        }

        foreach (app(PurchaseService::class)->deliveries() as $delivery) {
            foreach ($delivery->lines as $line) {
                $add($delivery->date, $line->product_id, MovementType::StockIn, 'Delivery', $delivery->number, $line->accepted, $delivery->received_by,
                    $line->rejected ? "{$line->rejected} rejected: ".mb_strtolower($line->reject_reason->label()) : null, (float) $line->unit_cost);
            }
        }

        foreach (app(SupplierReturnService::class)->list() as $return) {
            foreach ($return->lines as $line) {
                $add($return->date, $line->product_id, MovementType::StockOut, 'Supplier return', $return->number, -$line->quantity, $return->returned_by, $return->reason);
            }
        }

        foreach (app(StockCountService::class)->list()->where('status', CountStatus::Completed) as $count) {
            foreach ($count->lines as $line) {
                $add($count->completed_at, $line->product_id, MovementType::Adjustment, 'Physical count', $count->reference, (int) $line->variance, $count->counted_by, 'Count variance', $line->cost);
            }
        }

        // Stock adjustments (the audit trail has their entries).
        $add('2026-12-06 17:10', 8, MovementType::Adjustment, 'Adjustment', 'ADJ-0008', -1, 'Store Owner', 'Display unit torn: written off');
        $add('2026-12-07 08:25', 5, MovementType::Adjustment, 'Adjustment', 'ADJ-0009', -1, 'Store Owner', 'Damaged in storage: cracked casing');

        // Oldest first, so ids follow time; same-time rows keep their order.
        foreach ($rows->sortBy('at')->values()->chunk(200) as $chunk) {
            DB::table('stock_movements')->insert($chunk->values()->all());
        }
    }
}
