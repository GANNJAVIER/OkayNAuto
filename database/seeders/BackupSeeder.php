<?php

namespace Database\Seeders;

use App\Services\Admin\BackupService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Phase 5 sample records: the backup history, the one restore and the daily
 * schedule the Backup & Restore screen was built with. Their files do not
 * exist, so they cannot be downloaded or restored; Back up now makes real ones.
 */
class BackupSeeder extends Seeder
{
    public function run(): void
    {
        $owner = DB::table('users')->where('name', 'Store Owner')->value('id');

        // [id, started at, type, size MB (null: failed), error, by owner?, note]
        $backups = [
            [1, '2026-11-29 19:00', 'automatic', 43.9, null, false, null],
            [2, '2026-11-30 18:40', 'before_restore', 44.0, null, true, 'Made automatically before restoring backup-20261129-1900.dump.'],
            [3, '2026-11-30 19:00', 'manual', null, 'Not enough disk space (needs 45 MB, 12 MB free).', true, null],
            [4, '2026-12-01 19:00', 'automatic', 44.3, null, false, null],
            [5, '2026-12-02 19:00', 'automatic', 44.6, null, false, null],
            [6, '2026-12-03 19:00', 'automatic', null, 'Backup drive D: was not connected.', false, null],
            [7, '2026-12-04 19:00', 'automatic', 45.1, null, false, null],
            [8, '2026-12-05 16:10', 'manual', 45.7, null, true, 'Before adding new user accounts.'],
            [9, '2026-12-05 19:00', 'automatic', 45.8, null, false, null],
            [10, '2026-12-06 19:00', 'automatic', 46.2, null, false, null],
        ];

        foreach ($backups as [$id, $at, $type, $mb, $error, $byOwner, $note]) {
            $started = Carbon::parse($at);
            DB::table('backups')->insert([
                'id' => $id,
                'file_name' => 'backup-'.$started->format('Ymd-Hi').'.dump',
                'type' => $type,
                'status' => $error ? 'failed' : 'completed',
                'size_bytes' => $mb === null ? null : (int) round($mb * 1024 * 1024),
                'started_at' => $started,
                'finished_at' => $error ? null : $started->copy()->addSeconds(38),
                'usb_copied_at' => $id === 10 ? $started->copy()->addMinutes(5) : null,
                'error' => $error,
                'note' => $note,
                'created_by' => $byOwner ? $owner : null,
            ]);
        }
        DatabaseSeeder::syncIdSequence('backups');

        DB::table('backup_restores')->insert([
            'backup_id' => 1, 'file_name' => 'backup-20261129-1900.dump', 'backup_taken_at' => '2026-11-29 19:00',
            'safety_backup_id' => 2, 'reason' => 'Undo a price import with wrong costs.', 'status' => 'completed',
            'started_at' => '2026-11-30 18:45', 'finished_at' => '2026-11-30 18:46:12', 'restored_by' => $owner,
        ]);

        DB::table('backup_schedule')->insert([
            'id' => 1, 'enabled' => true, 'run_at' => '19:00', 'keep' => 14,
            // A folder on this computer, so Back up now works at once; the store sets its backup drive in the schedule.
            'location' => BackupService::defaultFolder(), 'copy_to_usb' => false, 'usb_location' => 'E:\\OkayNAuto',
            'updated_by' => $owner, 'updated_at' => '2026-11-30 18:35',
        ]);
    }
}
