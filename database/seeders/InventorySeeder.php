<?php

namespace Database\Seeders;

use App\Services\Inventory\CategoryService;
use App\Services\Inventory\ProductService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The 22 categories, the 10 sample products with their packs and price
 * history, and the three physical counts. Stock is each product's quantity
 * now; StockMovementSeeder then writes the ledger since Dec 1 that adds up to it.
 */
class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $at = '2026-08-01 08:00';
        foreach (CategoryService::NAMES as $i => $name) {
            DB::table('categories')->insert(['id' => $i + 1, 'name' => $name, 'created_by' => 1, 'created_at' => $at, 'updated_at' => $at]);
        }
        DatabaseSeeder::syncIdSequence('categories');
        $category = DB::table('categories')->pluck('id', 'name');

        $products = [
            [1, 'OIL-1040-1L', 'Engine Oil 10W-40 (1L)', 'Engine Oil', 'Petron', 'bottle', 240.00, 25, 48, ['box' => 12]],
            [2, 'ATF-DX3-1L', 'ATF Dexron III (1L)', 'Transmission Fluid', 'Shell', 'bottle', 265.00, 20, 22, ['box' => 12]],
            [3, 'FLT-OIL-01', 'Oil Filter', 'Oil Filters', 'Denso', 'piece', 180.00, 30, 9, []],
            [4, 'BRK-PAD-FR', 'Brake Pads (Front)', 'Brake Pads', 'Bendix', 'set', 1050.00, 25, 3, []],
            [5, 'BAT-NS40-MF', 'Battery NS40 Maintenance-Free', 'Batteries', 'Motolite', 'piece', 3400.00, 20, 6, []],
            [6, 'FLT-AIR-02', 'Air Filter', 'Air Filters', 'Denso', 'piece', 290.00, 30, 15, []],
            [7, 'SPK-PLG-IR', 'Spark Plug (Iridium)', 'Spark Plugs', 'NGK', 'piece', 420.00, 30, 30, ['box' => 4]],
            [8, 'WPR-BLD-22', 'Wiper Blade 22"', 'Wiper Blades', 'Bosch', 'piece', 280.00, 30, 0, ['box' => 10]],
            [9, 'CLT-GRN-4L', 'Coolant Green (4L)', 'Coolant', 'Prestone', 'gallon', 610.00, 25, 11, ['case' => 4]],
            [10, 'BLB-H4-12V', 'Headlight Bulb H4 12V', 'Bulbs', 'Philips', 'piece', 160.00, 30, 26, ['box' => 10]],
        ];

        foreach ($products as [$id, $sku, $name, $categoryName, $brand, $unit, $cost, $markup, $stock, $packs]) {
            DB::table('products')->insert([
                'id' => $id, 'sku' => $sku, 'name' => $name, 'category_id' => $category[$categoryName], 'brand' => $brand, 'unit' => $unit,
                'cost' => $cost, 'markup' => $markup, 'stock' => $stock, 'created_by' => 1, 'updated_by' => 1,
                'created_at' => $at, 'updated_at' => '2026-12-06 11:35',
            ]);
            foreach ($packs as $packUnit => $quantity) {
                DB::table('product_conversions')->insert(['product_id' => $id, 'unit' => $packUnit, 'quantity' => $quantity]);
            }

            // Added in August, markup changed in October, new cost on Dec 6: every product
            // but wipers came on DR-0031 at Bayview's new prices; wipers were out of
            // stock, so their cost was updated from the same price list by hand.
            $oldCost = round($cost * 0.95);
            $oldMarkup = max(min(config('okaynauto.markup_rates')), $markup - 5);
            $history = [
                ['2026-08-01 08:00', 'Product added', null, $oldCost, $oldMarkup, 1],
                ['2026-10-15 09:00', 'Markup changed', null, $oldCost, $markup, 1],
                $id === 8
                    ? ['2026-12-06 11:35', 'Cost changed', 'New Bayview price list (Dec 6); none on DR-0031', $cost, $markup, 1]
                    : ['2026-12-06 11:35', 'Cost changed', 'New cost on delivery DR-0031', $cost, $markup, 4],
            ];
            foreach ($history as [$when, $change, $note, $entryCost, $entryMarkup, $user]) {
                DB::table('product_prices')->insert([
                    'product_id' => $id, 'at' => $when, 'change' => $change, 'note' => $note, 'cost' => $entryCost,
                    'markup' => $entryMarkup, 'price' => ProductService::priceFor($entryCost, $entryMarkup), 'user_id' => $user,
                ]);
            }
        }
        DatabaseSeeder::syncIdSequence('products');

        // Physical counts: [id, date, scope, user, status, started, completed, notes, [product => [recorded, counted]]]
        $counts = [
            [11, '2026-11-26', 'Oil Filters, Air Filters', 4, 'completed', null, '2026-11-26 16:00', null, [3 => [21, 21], 6 => [18, 18]]],
            [12, '2026-12-03', 'All products', 1, 'completed', null, '2026-12-03 17:30', 'Month-start count', [
                1 => [66, 66], 2 => [31, 31], 3 => [10, 9], 4 => [3, 3], 5 => [5, 5], 6 => [16, 16], 7 => [42, 42], 8 => [2, 1], 9 => [7, 7], 10 => [32, 34],
            ]],
            [13, '2026-12-07', 'Batteries, Bulbs', 4, 'in_progress', '2026-12-07 08:40', null, null, [5 => [6, 6], 10 => [30, null]]],
        ];
        $costs = DB::table('products')->pluck('cost', 'id');
        foreach ($counts as [$id, $date, $scope, $user, $status, $started, $completed, $notes, $lines]) {
            DB::table('stock_counts')->insert([
                'id' => $id, 'date' => $date, 'scope' => $scope, 'counted_by' => $user, 'status' => $status,
                'started_at' => $started, 'completed_at' => $completed, 'notes' => $notes,
            ]);
            foreach ($lines as $productId => [$recorded, $counted]) {
                DB::table('stock_count_lines')->insert([
                    'stock_count_id' => $id, 'product_id' => $productId, 'recorded' => $recorded, 'counted' => $counted, 'unit_cost' => $costs[$productId],
                ]);
            }
        }
        DatabaseSeeder::syncIdSequence('stock_counts');
    }
}
