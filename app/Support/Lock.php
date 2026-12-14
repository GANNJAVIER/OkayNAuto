<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Row locks for a save, taken by the procedure row_lock: SELECT … FOR UPDATE
 * needs the UPDATE privilege, which the website no longer has (it writes only
 * through procedures). The lock belongs to the transaction, so call these
 * inside DB::transaction(); it is held until the save commits or fails.
 */
class Lock
{
    /**
     * Locks the rows (all of them when $ids is null), in id order.
     *
     * @param  array<int, int>|null  $ids
     */
    public static function rows(string $table, ?array $ids): void
    {
        if ($ids === []) {
            return;
        }
        Procedure::call('row_lock', ['table' => $table, 'ids' => $ids === null ? null : array_values(array_map('intval', $ids))]);
    }

    /**
     * Locks one row and reads it, or null when there is no such row.
     */
    public static function row(string $table, int $id): ?object
    {
        self::rows($table, [$id]);

        return DB::table($table)->where('id', $id)->first();
    }
}
