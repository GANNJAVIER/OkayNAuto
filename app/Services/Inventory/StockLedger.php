<?php

namespace App\Services\Inventory;

use App\Enums\MovementType;
use App\Support\Lock;
use App\Support\Procedure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only way stock on hand changes (CONVENTIONS section 15): one
 * stock_movements row, in the caller's transaction. The database does the
 * rest (trigger stock_movement_apply): it fills in the unit cost, changes the
 * product's stock, refuses to go below zero and raises or resolves the
 * low-stock alert. It has no dependencies, so every module can use it: Inventory
 * now (new products, adjustments, counts), Purchasing and Sales in their
 * backend phases (deliveries, supplier returns, sales, returns).
 *
 * Call it inside DB::transaction(). It locks the product row (SELECT … FOR
 * UPDATE), so two people changing the same product's stock wait for each
 * other and the total can never go below zero.
 */
class StockLedger
{
    /**
     * Locks the products (in id order, so two transactions never wait for each
     * other in a circle) and gives their stock now.
     *
     * @param  array<int, int>  $productIds
     * @return array<int, int> product id => stock
     */
    public static function lock(array $productIds): array
    {
        $ids = array_values(array_unique($productIds));
        sort($ids);

        Lock::rows('products', $ids);

        return DB::table('products')->whereIn('id', $ids)->orderBy('id')
            ->pluck('stock', 'id')->map(fn ($stock) => (int) $stock)->all();
    }

    /**
     * Adds a movement and changes the product's stock by $quantity.
     *
     * @return array{before: int, after: int}
     *
     * @throws ValidationException when the stock would go below zero ($field names the form field)
     */
    public static function post(
        int $productId,
        MovementType $type,
        string $source,
        string $reference,
        int $quantity,
        ?string $notes = null,
        ?float $unitCost = null,
        string $field = 'quantity',
    ): array {
        $before = self::lock([$productId])[$productId] ?? throw new \InvalidArgumentException("No product $productId.");
        $after = $before + $quantity;

        if ($after < 0) {
            throw ValidationException::withMessages([$field => "Only {$before} in stock: the stock cannot go below zero."]);
        }

        Procedure::call('stock_post', [
            'actor' => auth()->id(),
            'product_id' => $productId,
            'type' => $type,
            'source' => $source,
            'reference' => $reference,
            'quantity' => $quantity,
            'unit_cost' => $unitCost, // null: the trigger uses the product's cost
            'notes' => $notes === null ? null : mb_substr($notes, 0, 255),
        ], $field);

        return ['before' => $before, 'after' => $after];
    }
}
