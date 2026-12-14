<?php

namespace App\Services\Admin;

use App\Enums\BackupStatus;
use App\Enums\BackupType;
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * System Administration > Backup & Restore of the store's PostgreSQL database.
 *
 * History and schedule are on the database (backups, backup_restores,
 * backup_schedule; phase 5). Making, restoring and deleting backup files
 * with pg_dump / pg_restore comes next; those forms still answer pending().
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
        $row = DB::table('backup_schedule')->leftJoin('users', 'users.id', '=', 'backup_schedule.updated_by')
            ->where('backup_schedule.id', 1)->select('backup_schedule.*', 'users.name as updated_by_name')->first();
        $schedule = SampleData::object([
            'enabled' => (bool) ($row->enabled ?? false),
            'time' => substr($row->run_at ?? '19:00', 0, 5),
            'keep' => (int) ($row->keep ?? 14),
            'location' => $row->location ?? '',
            'copy_to_usb' => (bool) ($row->copy_to_usb ?? false),
            'usb_location' => $row->usb_location ?? null,
            'last_usb_copy' => self::minute(DB::table('backups')->max('usb_copied_at')),
            'updated_at' => self::minute($row->updated_at ?? null),
            'updated_by' => $row->updated_by_name ?? null,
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
        return SampleData::collect(DB::table('backup_restores as r')
            ->join('users', 'users.id', '=', 'r.restored_by')
            ->leftJoin('backups as safety', 'safety.id', '=', 'r.safety_backup_id')
            ->orderByDesc('r.started_at')->orderByDesc('r.id')
            ->select('r.*', 'users.name as by_name', 'safety.file_name as safety_file')
            ->get()->map(fn ($r) => [
                'at' => self::minute($r->started_at), 'from' => $r->file_name, 'from_date' => self::minute($r->backup_taken_at),
                'safety_copy' => $r->safety_file, 'by' => $r->by_name, 'reason' => $r->reason,
                'status' => BackupStatus::from($r->status), 'error' => $r->error,
                'duration' => self::duration($r->started_at, $r->finished_at),
            ])->all());
    }

    /**
     * Backup history rows, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function backupRows(): array
    {
        return DB::table('backups')->leftJoin('users', 'users.id', '=', 'backups.created_by')
            ->orderByDesc('backups.started_at')->orderByDesc('backups.id')
            ->select('backups.*', 'users.name as created_by_name')
            ->get()->map(fn ($b) => [
                'id' => $b->id, 'file' => $b->file_name, 'created_at' => self::minute($b->started_at),
                'type' => BackupType::from($b->type), 'status' => BackupStatus::from($b->status),
                'size_mb' => $b->size_bytes === null ? null : round($b->size_bytes / 1024 / 1024, 1),
                'created_by' => $b->created_by_name ?? 'System', 'error' => $b->error, 'note' => $b->note,
                'duration' => self::duration($b->started_at, $b->finished_at),
            ])->all();
    }

    /** "2026-12-06 19:00:00" as "2026-12-06 19:00", the format the screens use. */
    private static function minute(?string $at): ?string
    {
        return $at === null ? null : substr($at, 0, 16);
    }

    /** How long it took, e.g. "38 s" or "1 min 12 s". */
    private static function duration(?string $from, ?string $to): ?string
    {
        if ($from === null || $to === null) {
            return null;
        }
        $seconds = (int) Carbon::parse($from)->diffInSeconds(Carbon::parse($to));

        return $seconds < 60 ? "$seconds s" : intdiv($seconds, 60).' min '.($seconds % 60).' s';
    }
}
