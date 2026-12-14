<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The sample records the screens were built with (Dec 2026), for development
 * and the tests (`php artisan migrate:fresh --seed`). Phase 0 seeds the
 * Foundation tables; each later phase adds its module's seeder here.
 *
 * Not for the store install: there, the owner account is created on install
 * and the store starts from its own records.
 */
class DatabaseSeeder extends Seeder
{
    /** Password of every sample account (owner, maricel, ana.reyes…). Development only. */
    public const SAMPLE_PASSWORD = 'okaynauto2026';

    public function run(): void
    {
        // Sample records are not "changes made directly in the database" (the
        // audit_direct_change trigger): mark this session as maintenance.
        DB::statement("SET okaynauto.maintenance = 'on'");

        $this->call([
            UserSeeder::class,
            RolePermissionSeeder::class,
            SettingSeeder::class,
            AuditLogSeeder::class,
            DocumentSequenceSeeder::class,
            // Phase 1: Inventory and Suppliers. The ledger last: it reads the seeded
            // sales, returns and deliveries, which need the products and suppliers.
            InventorySeeder::class,
            SupplierSeeder::class,
            // Phase 2: Purchasing and Accounts Payable.
            PurchasingSeeder::class,
            // Phase 3: trusted customers, sales and returns.
            SalesSeeder::class,
            // Phase 4: customer payments.
            BillingSeeder::class,
            // Phase 5: backup history and schedule.
            BackupSeeder::class,
            StockMovementSeeder::class,
        ]);

        DB::statement('RESET okaynauto.maintenance');
    }

    /**
     * After inserting rows with fixed ids, move the table's id sequence past them
     * so the next row the app adds gets a new id.
     */
    public static function syncIdSequence(string $table): void
    {
        DB::statement("SELECT setval(pg_get_serial_sequence('{$table}', 'id'), (SELECT MAX(id) FROM {$table}))");
    }
}
