<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Client decision (Dec 2026): phone numbers are digits only (an optional
 * leading + for international numbers). The forms now strip spaces, dashes
 * and brackets before saving (App\Support\Input); this does the same to the
 * numbers already saved, so editing a record later does not show a "phone
 * changed" entry in the audit log for a number that did not change.
 *
 * Only values that become a valid number (7 to 13 digits) are touched; a
 * fresh database is already seeded with digits, so nothing happens there.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'suppliers' => 'phone',
        'supplier_agents' => 'phone',
        'customers' => 'phone',
        'users' => 'phone',
    ];

    public function up(): void
    {
        // Maintenance mode: a direct UPDATE is otherwise logged by the *_audit_direct triggers.
        DB::transaction(function () {
            DB::statement("SELECT set_config('okaynauto.maintenance', 'on', true)");
            foreach (self::COLUMNS as $table => $column) {
                DB::statement(<<<SQL
                    UPDATE {$table}
                       SET {$column} = CASE WHEN btrim({$column}) LIKE '+%' THEN '+' ELSE '' END || regexp_replace({$column}, '[^0-9]', '', 'g')
                     WHERE {$column} ~ '[^0-9+]'
                       AND regexp_replace({$column}, '[^0-9]', '', 'g') ~ '^[0-9]{7,13}$'
                SQL);
            }
        });
    }

    public function down(): void
    {
        // The old formatting (spaces, dashes) is not kept; the digits are the same number.
    }
};
