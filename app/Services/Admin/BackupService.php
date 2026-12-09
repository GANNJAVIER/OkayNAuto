<?php

namespace App\Services\Admin;

use App\Enums\BackupStatus;
use App\Enums\BackupType;
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * System Administration > Backup & Restore of the store's PostgreSQL database.
 *
 * Frontend-first: sample data. In phase 2 backups are made with pg_dump by a
 * scheduled task, listed from a backups table, and restored with pg_restore
 * after an automatic safety copy.
 */
class BackupService
{
    /** Word the owner types to confirm a restore. */
    public const RESTORE_PHRASE = 'RESTORE';

    /** Largest backup file that can be uploaded for a restore, in MB. */
    public const MAX_UPLOAD_MB = 500;

    /**
     * Backups, newest first.
     */
    public function backups(): Collection
    {
        $latest = null;

        return SampleData::collect($this->backupRows())
            ->sortByDesc('created_at')
            ->values()
            ->map(function (object $backup) use (&$latest) {
                $backup->is_latest = false;
                if ($latest === null && $backup->status === BackupStatus::Completed) {
                    $latest = $backup->id;
                    $backup->is_latest = true;
                }

                return $backup;
            });
    }

    public function find(int $id): ?object
    {
        return $this->backups()->firstWhere('id', $id);
    }

    /**
     * Automatic backup schedule and where files are kept.
     */
    public function schedule(): object
    {
        $schedule = SampleData::object([
            'enabled' => true,
            'time' => '19:00',
            'keep' => 14,
            'location' => 'D:\\OkayNAuto\\Backups',
            'copy_to_usb' => true,
            'usb_location' => 'E:\\OkayNAuto',
            'last_usb_copy' => '2026-12-06 19:05',
            'updated_at' => '2026-11-30 18:35',
            'updated_by' => 'Store Owner',
        ]);

        // Next run: today at the set time, or tomorrow if that time has passed.
        $next = Carbon::parse(SampleData::TODAY.' 08:45')->setTimeFromTimeString($schedule->time);
        $schedule->next_run = $next->toDateTimeString();

        return $schedule;
    }

    /**
     * Disk space on the backup drive, in MB.
     *
     * @return array<string, float|int>
     */
    public function storage(): array
    {
        $used = round($this->backups()->where('status', BackupStatus::Completed)->sum('size_mb'), 1);

        return ['used_mb' => $used, 'free_mb' => 18_420, 'total_mb' => 119_240];
    }

    /**
     * Past restores, newest first.
     */
    public function restores(): Collection
    {
        return SampleData::collect([
            [
                'at' => '2026-11-30 18:45', 'from' => 'backup-20261129-1900.dump', 'from_date' => '2026-11-29 19:00',
                'safety_copy' => 'backup-20261130-1840.dump', 'by' => 'Store Owner',
                'reason' => 'Undo a price import with wrong costs.', 'status' => BackupStatus::Completed, 'duration' => '1 min 12 s',
            ],
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function backupRows(): array
    {
        $auto = fn (int $id, string $at, ?float $size, ?string $error = null) => [
            'id' => $id, 'file' => 'backup-'.str_replace(['-', ' ', ':'], ['', '-', ''], substr($at, 0, 16)).'.dump',
            'created_at' => $at, 'type' => BackupType::Automatic, 'size_mb' => $size, 'created_by' => 'System',
            'status' => $error ? BackupStatus::Failed : BackupStatus::Completed, 'error' => $error, 'note' => null, 'duration' => $error ? null : '38 s',
        ];

        return [
            $auto(1, '2026-11-29 19:00', 43.9),
            [...$auto(2, '2026-11-30 18:40', 44.0), 'type' => BackupType::BeforeRestore, 'created_by' => 'Store Owner',
                'note' => 'Made automatically before restoring backup-20261129-1900.dump.'],
            [...$auto(3, '2026-11-30 19:00', null, 'Not enough disk space (needs 45 MB, 12 MB free).'), 'type' => BackupType::Manual, 'created_by' => 'Store Owner'],
            $auto(4, '2026-12-01 19:00', 44.3),
            $auto(5, '2026-12-02 19:00', 44.6),
            $auto(6, '2026-12-03 19:00', null, 'Backup drive D: was not connected.'),
            $auto(7, '2026-12-04 19:00', 45.1),
            [...$auto(8, '2026-12-05 16:10', 45.7), 'type' => BackupType::Manual, 'created_by' => 'Store Owner', 'note' => 'Before adding new user accounts.'],
            $auto(9, '2026-12-05 19:00', 45.8),
            $auto(10, '2026-12-06 19:00', 46.2),
        ];
    }
}
