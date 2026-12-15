<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Store hours (client): Monday to Saturday 7 AM to 3 PM, Sunday 7 AM to 12 NN.
 * Transactions happen only while the shop is open (App\Support\StoreHours), so
 * the sales and purchasing records already in the database that fall outside
 * those hours get times inside them:
 *
 *  1. generate_sales_history() is replaced by the version that uses the store
 *     hours (it assumed 8 AM to 6 PM every day).
 *  2. The generated receipts (SR-1000001 on) made with the old version: each
 *     day's 8 AM–6 PM is fitted into that day's store hours, in proportion, so
 *     every receipt keeps its day and its place in the day (ids still follow
 *     time). Their stock movements follow; the customer payments made with them
 *     are recorded within store hours too.
 *  3. The seeded sales, returns, cancellation, purchase orders, delivery and
 *     supplier return outside store hours (the seeders now have the new times),
 *     with their stock movements and audit entries, and sale SR-0168 made while
 *     testing after closing. Each row changes only if it still has its old time.
 *
 * Nothing changes on a new database: the rows are not there yet when this runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        (require __DIR__.'/2026_12_15_000300_create_sales_history_generator.php')->up();

        $tables = ['sales', 'sale_returns', 'purchase_orders', 'deliveries', 'supplier_returns', 'customer_payments', 'stock_movements', 'audit_logs', 'users', 'sign_in_attempts'];
        foreach ($tables as $table) {
            DB::statement("ALTER TABLE $table DISABLE TRIGGER USER");
        }

        // 2. The generated history, if it was made with the 8 AM–6 PM version.
        $closed = "(sold_at::time < time '07:00' OR sold_at::time >= CASE WHEN extract(isodow FROM sold_at) = 7 THEN time '12:00' ELSE time '15:00' END)";
        if (DB::selectOne("SELECT EXISTS (SELECT 1 FROM sales WHERE id >= 1000001 AND $closed) AS old")->old) {
            DB::unprepared(<<<'SQL'
                UPDATE sales SET sold_at = sold_at::date + time '07:00'
                    + make_interval(secs => floor(extract(epoch FROM sold_at - (sold_at::date + time '08:00'))
                                                  * CASE extract(isodow FROM sold_at) WHEN 7 THEN 18000 ELSE 28800 END / 36000))
                WHERE id >= 1000001 AND sold_at::time >= time '08:00';

                UPDATE stock_movements m SET at = s.sold_at
                FROM sales s
                WHERE m.source = 'Sale' AND m.reference ~ '^SR-[0-9]{7}$' AND s.id = substr(m.reference, 4)::bigint AND m.at <> s.sold_at;

                UPDATE customer_payments SET recorded_at = paid_on + time '07:30'
                    + make_interval(mins => floor(extract(epoch FROM recorded_at - (paid_on + time '10:00')) / 60
                                                  * CASE extract(isodow FROM paid_on) WHEN 7 THEN 270 ELSE 450 END / 360)::integer)
                WHERE id >= 1000001 AND recorded_at >= paid_on + time '10:00';
                SQL);
        }

        // 3. Seeded and test records: [table, column, id, old time, new time].
        $moves = [
            ['sales', 'sold_at', 118, '2026-10-25 16:30', '2026-10-25 11:30'],
            ['sales', 'sold_at', 125, '2026-11-20 15:10', '2026-11-20 14:10'],
            ['sales', 'sold_at', 138, '2026-12-01 15:30', '2026-12-01 14:00'],
            ['sales', 'sold_at', 139, '2026-12-01 16:50', '2026-12-01 14:45'],
            ['sales', 'sold_at', 143, '2026-12-02 16:25', '2026-12-02 14:40'],
            ['sales', 'sold_at', 147, '2026-12-03 16:00', '2026-12-03 14:50'],
            ['sales', 'sold_at', 151, '2026-12-04 15:15', '2026-12-04 14:35'],
            ['sales', 'sold_at', 156, '2026-12-05 16:10', '2026-12-05 14:45'],
            ['sales', 'sold_at', 159, '2026-12-06 13:05', '2026-12-06 11:35'],
            ['sales', 'sold_at', 160, '2026-12-06 14:20', '2026-12-06 11:45'],
            ['sales', 'sold_at', 161, '2026-12-06 15:40', '2026-12-06 11:55'],
            ['sales', 'sold_at', 167, '2026-12-07 15:20', '2026-12-07 14:40'],
            ['sales', 'sold_at', 168, '2026-12-14 17:02:01', '2026-12-14 14:55:01'],
            ['sales', 'cancel_requested_at', 146, '2026-12-06 16:05', '2026-12-06 10:05'],
            ['sales', 'cancel_decided_at', 146, '2026-12-06 16:12', '2026-12-06 10:12'],
            ['sale_returns', 'returned_at', 11, '2026-12-02 16:00', '2026-12-02 14:50'],
            ['sale_returns', 'returned_at', 12, '2026-12-06 16:20', '2026-12-06 10:20'],
            ['purchase_orders', 'ordered_at', 58, '2026-11-26 15:30', '2026-11-26 14:30'],
            ['purchase_orders', 'ordered_at', 60, '2026-12-04 16:00', '2026-12-04 14:20'],
            ['deliveries', 'received_at', 27, '2026-11-14 15:10', '2026-11-14 14:10'],
            ['supplier_returns', 'returned_at', 4, '2026-12-04 16:00', '2026-12-04 14:00'],
            // The audit trail tells the same story.
            ['audit_logs', 'at', 17, '2026-12-06 13:20', '2026-12-06 11:40'],
            ['audit_logs', 'at', 18, '2026-12-06 16:05', '2026-12-06 10:05'],
            ['audit_logs', 'at', 20, '2026-12-06 16:20', '2026-12-06 10:20'],
            ['audit_logs', 'at', 22, '2026-12-06 16:12', '2026-12-06 10:12'],
            ['audit_logs', 'at', 26, '2026-12-07 15:20', '2026-12-07 14:40'],
            ['audit_logs', 'at', 34, '2026-12-04 16:00', '2026-12-04 14:00'],
        ];
        foreach ($moves as [$table, $column, $id, $old, $new]) {
            DB::update("UPDATE $table SET $column = ? WHERE id = ? AND $column = ?", [$new, $id, $old]);
        }
        DB::update("UPDATE audit_logs SET description = 'Requested by Maricel Dela Cruz at 10:05 AM.'
            WHERE id = 22 AND description = 'Requested by Maricel Dela Cruz at 4:05 PM.'");
        // SR-0168 and the sign-in before it; Paolo's sign-in before his Dec 6 sales.
        DB::update("UPDATE audit_logs SET at = ? WHERE reference = 'SR-0168' AND at = ?", ['2026-12-14 14:55:01', '2026-12-14 17:02:01']);
        foreach ([['maricel', '2026-12-14 16:59:41', '2026-12-14 14:52:41'], ['paolo', '2026-12-06 13:01', '2026-12-06 11:31']] as [$username, $old, $new]) {
            DB::update("UPDATE audit_logs SET at = ? WHERE action = 'Signed in' AND reference = ? AND at = ?", [$new, $username, $old]);
            DB::update('UPDATE sign_in_attempts SET at = ? WHERE username = ? AND at = ?', [$new, $username, $old]);
            DB::update('UPDATE users SET last_login_at = ? WHERE username = ? AND last_login_at = ?', [$new, $username, $old]);
        }

        // Their stock movements (Dec 1 onward) follow the records.
        DB::unprepared(<<<'SQL'
            UPDATE stock_movements m SET at = s.sold_at FROM sales s
            WHERE m.source = 'Sale' AND s.id IN (138, 139, 143, 147, 151, 156, 159, 160, 161, 167, 168)
              AND m.reference = 'SR-' || lpad(s.id::text, 4, '0') AND m.at <> s.sold_at;
            UPDATE stock_movements m SET at = r.returned_at FROM sale_returns r
            WHERE m.source IN ('Sales return', 'Exchange') AND r.id = 12 AND m.reference = 'RT-0012' AND m.at <> r.returned_at;
            UPDATE stock_movements m SET at = r.returned_at FROM supplier_returns r
            WHERE m.source = 'Supplier return' AND r.id = 4 AND m.reference = 'SRN-0004' AND m.at <> r.returned_at;
            SQL);

        foreach ($tables as $table) {
            DB::statement("ALTER TABLE $table ENABLE TRIGGER USER");
        }
    }

    public function down(): void
    {
        // The old times broke the store hours; there is nothing to go back to.
    }
};
