<?php

namespace App\Services\Admin;

use App\Enums\AuditEvent;
use App\Enums\BackupStatus;
use App\Enums\BackupType;
use App\Support\Procedure;
use App\Support\SampleData;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;

/**
 * System Administration > Backup & Restore of the store's PostgreSQL database.
 *
 * A backup is one pg_dump file (custom format, compressed) in the backup
 * folder, optionally copied to a USB drive; a restore loads one with
 * pg_restore in a single transaction (all or nothing), after a safety copy of
 * the current data. Both run as the owner of the tables (connection
 * pgsql_owner): pg_restore must drop and recreate them. This owner-only page
 * is the only part of the website that uses that login.
 *
 * The history (backups, backup_restores, backup_schedule) is written through
 * owner-only stored procedures (…000600_create_backup_procedures.php). The
 * daily automatic backup is `php artisan okaynauto:backup`, run every minute
 * by the scheduler (routes/console.php).
 */
class BackupService
{
    /** Word the owner types to confirm a restore. */
    public const RESTORE_PHRASE = 'RESTORE';

    /** Largest backup file that can be uploaded for a restore, in MB. */
    public const MAX_UPLOAD_MB = 500;

    /** A restore that waits longer than this for another user's save gives up (nothing changes). */
    private const LOCK_TIMEOUT = '60s';

    /** Objects every OkayNAuto backup holds; a file without them is refused before anything is changed. */
    private const MARKERS = ['TABLE public sales ', 'TABLE public backups ', 'PROCEDURE public backup_history_keep(bigint, jsonb, jsonb, jsonb)'];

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
            'location' => $row->location ?? self::defaultFolder(),
            'copy_to_usb' => (bool) ($row->copy_to_usb ?? false),
            'usb_location' => $row->usb_location ?? null,
            'last_usb_copy' => self::minute(DB::table('backups')->max('usb_copied_at')),
            'updated_at' => self::minute($row->updated_at ?? null),
            'updated_by' => $row->updated_by_name ?? null,
        ]);

        // Next run: today at the set time, or tomorrow once today's has run.
        $next = now()->setTimeFromTimeString($schedule->time)->startOfMinute();
        if ($this->ranToday($schedule)) {
            $next->addDay();
        }
        $schedule->next_run = $next->toDateTimeString();

        return $schedule;
    }

    /**
     * Disk space on the backup drive, in MB (null when the folder's drive is not there).
     *
     * @return array{used_mb: float, free_mb: ?float, total_mb: ?float}
     */
    public function storage(): array
    {
        $used = round($this->backups()->where('status', BackupStatus::Completed)->sum('size_mb'), 1);
        $folder = $this->schedule()->location;
        $drive = is_dir($folder) ? $folder : dirname($folder);
        $free = is_dir($drive) ? @disk_free_space($drive) : false;
        $total = is_dir($drive) ? @disk_total_space($drive) : false;

        return [
            'used_mb' => $used,
            'free_mb' => $free === false ? null : round($free / 1048576),
            'total_mb' => $total === false || $total == 0 ? null : round($total / 1048576),
        ];
    }

    /**
     * High availability: whether the website is on the primary database or a
     * standby, and each standby's state (replication_status(), migration
     * …000700). A standby whose last answer is older than a minute, or that
     * is not streaming, needs attention.
     *
     * @return object{role: string, address: ?string, standbys: Collection}
     */
    public function replication(): object
    {
        $rows = collect(DB::select('SELECT * FROM replication_status()'));
        $first = $rows->first();

        return (object) [
            'role' => $first->server_role ?? 'primary',
            'address' => $first->server_address === '::1' || $first->server_address === '127.0.0.1' ? 'this computer' : $first?->server_address,
            'standbys' => $rows->filter(fn ($r) => $r->standby_address !== null || $r->slot_name !== null)->map(fn ($r) => (object) [
                'address' => $r->standby_address, 'slot' => $r->slot_name, 'state' => $r->state ?? 'not connected',
                'behind_kb' => $r->behind_bytes === null ? null : round($r->behind_bytes / 1024, 1),
                'lag_seconds' => $r->replay_lag === null ? null : round(Carbon::parse('00:00')->diffInMilliseconds(Carbon::parse($r->replay_lag)) / 1000, 2),
                'last_reply' => $r->last_reply === null ? null : Carbon::parse($r->last_reply)->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s'),
                'healthy' => $r->state === 'streaming' && $r->last_reply !== null && Carbon::parse($r->last_reply)->diffInSeconds(now(), true) < 60,
            ])->values(),
        ];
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
     * Makes a backup now with pg_dump and records it, completed or failed (a failed
     * backup is kept in the history with its reason). Automatic backups then remove
     * the automatic backups beyond the number to keep.
     */
    public function backUp(BackupType $type, ?string $note = null): object
    {
        return $this->exclusively(fn () => $this->dump($type, $note));
    }

    /**
     * Runs the daily automatic backup when it is due: the schedule is on, its time
     * has come today and no automatic backup has run since. Returns the backup, or
     * null when nothing was due.
     */
    public function backUpIfDue(): ?object
    {
        $schedule = $this->schedule();
        if (! $schedule->enabled || now()->format('H:i') < $schedule->time || $this->ranToday($schedule)) {
            return null;
        }

        return $this->backUp(BackupType::Automatic);
    }

    /**
     * Saves the daily schedule. The backup folder (and the USB folder, when used)
     * must exist or be creatable now, so the next backup does not fail on it.
     *
     * @param  array{enabled: bool, time: ?string, keep: ?int, location: string, copy_to_usb: bool, usb_location: ?string}  $data
     */
    public function saveSchedule(array $data): void
    {
        $data['location'] = rtrim(trim($data['location']), '\\/');
        if (! self::makeFolder($data['location'])) {
            throw ValidationException::withMessages(['location' => 'This folder cannot be created. Check that the drive is connected.']);
        }
        if ($data['copy_to_usb']) {
            $data['usb_location'] = rtrim(trim((string) $data['usb_location']), '\\/');
            if (! self::makeFolder($data['usb_location'])) {
                throw ValidationException::withMessages(['usb_location' => 'This folder cannot be created. Plug in the USB drive, or turn off the USB copy.']);
            }
        }

        $old = $this->schedule();
        DB::transaction(function () use ($data, $old) {
            Procedure::call('backup_schedule_save', [
                'actor' => auth()->id(), 'enabled' => $data['enabled'], 'run_at' => $data['time'], 'keep' => $data['keep'],
                'location' => $data['location'], 'copy_to_usb' => $data['copy_to_usb'], 'usb_location' => $data['usb_location'],
            ]);

            $show = fn (object $s) => [
                'Automatic backup' => $s->enabled ? 'On' : 'Off', 'Time' => $s->time, 'Backups to keep' => (string) $s->keep,
                'Backup folder' => $s->location, 'Copy to USB' => $s->copy_to_usb ? 'Yes' : 'No', 'USB folder' => $s->usb_location,
            ];
            [$before, $after] = [$show($old), $show($this->schedule())];
            $changes = [];
            foreach ($after as $field => $value) {
                if ($before[$field] !== $value) {
                    $changes[] = ['field' => $field, 'old' => $before[$field], 'new' => $value];
                }
            }
            if ($changes) {
                app(AuditLogService::class)->record('Backups', AuditEvent::Updated, 'Changed the backup schedule', changes: $changes);
            }
        });
    }

    /**
     * Deletes a backup and its file. The newest good backup cannot be deleted.
     */
    public function delete(int $id): object
    {
        $backup = $this->find($id) ?? throw ValidationException::withMessages(['form' => 'That backup does not exist.']);

        DB::transaction(function () use ($backup) {
            Procedure::call('backup_delete', ['actor' => auth()->id(), 'id' => $backup->id]);
            app(AuditLogService::class)->record('Backups', AuditEvent::System, 'Deleted backup', $backup->file,
                $backup->size_mb ? $backup->size_mb.' MB' : $backup->status->label());
        });
        if (is_file($backup->path)) {
            @unlink($backup->path);
        }

        return $backup;
    }

    /**
     * Replaces all the store's data with a listed backup's. See restoreFile().
     */
    public function restore(int $id, string $reason): object
    {
        $backup = $this->find($id) ?? throw ValidationException::withMessages(['form' => 'That backup does not exist.']);
        if ($backup->status === BackupStatus::Failed) {
            throw ValidationException::withMessages(['form' => "{$backup->file} failed and cannot be restored."]);
        }
        if (! is_file($backup->path)) {
            throw ValidationException::withMessages(['form' => "{$backup->file} is no longer in {$backup->folder}, so it cannot be restored."]);
        }

        return $this->restoreFile($backup->path, $backup->file, $reason, $backup->id, $backup->created_at);
    }

    /**
     * Replaces all the store's data with an uploaded backup file's (e.g. from the USB drive).
     */
    public function restoreUpload(UploadedFile $file, string $reason): object
    {
        return $this->restoreFile($file->getRealPath(), basename($file->getClientOriginalName()), $reason);
    }

    /**
     * The restore itself:
     * 1. checks the file is an OkayNAuto backup (pg_restore --list), or refuses;
     * 2. makes a safety copy of the current data, or refuses if that fails;
     * 3. reads the backup history, and the audit entries since the copy was made, as they are now;
     * 4. runs pg_restore --clean in one transaction: if anything fails, nothing changes;
     * 5. puts the history and those audit entries back (the restored copy has those of its
     *    own day), records the restore and writes the audit trail.
     *
     * @return object{file: string, safety: string, status: BackupStatus, error: ?string}
     */
    private function restoreFile(string $path, string $name, string $reason, ?int $backupId = null, ?string $takenAt = null): object
    {
        $this->checkArchive($path);

        return $this->exclusively(function () use ($path, $name, $reason, $backupId, $takenAt) {
            $safety = $this->dump(BackupType::BeforeRestore, "Made automatically before restoring $name.");
            if ($safety->status === BackupStatus::Failed) {
                throw ValidationException::withMessages(['form' => "The safety copy failed, so nothing was restored: {$safety->error}"]);
            }

            $history = [
                DB::table('backups')->orderBy('id')->get()->all(),
                DB::table('backup_restores')->orderBy('id')->get()->all(),
                // Entries since the copy was made (all of them for an uploaded file, whose date is unknown).
                DB::table('audit_logs')->when($takenAt, fn ($q) => $q->where('at', '>=', Carbon::parse($takenAt)->subDay()))
                    ->orderBy('id')->get()->all(),
            ];
            $started = now();
            $result = $this->run('pg_restore', ['--clean', '--if-exists', '--single-transaction', '--exit-on-error', $path],
                ['PGOPTIONS' => '-c lock_timeout='.self::LOCK_TIMEOUT]);
            $error = $result->successful() ? null : (self::firstError($result->errorOutput()) ?? 'pg_restore stopped without a message.');

            DB::transaction(function () use ($history, $error, $backupId, $name, $takenAt, $safety, $reason, $started) {
                if ($error === null) {
                    Procedure::call('backup_history_keep', [
                        'actor' => auth()->id(), 'backups' => $history[0], 'restores' => $history[1], 'audit' => $history[2],
                    ]);
                }
                Procedure::call('backup_restore_add', [
                    'actor' => auth()->id(), 'backup_id' => $backupId, 'file_name' => $name, 'backup_taken_at' => $takenAt,
                    'safety_backup_id' => $safety->id, 'reason' => $reason, 'status' => $error ? 'failed' : 'completed',
                    'error' => $error, 'started_at' => $started, 'finished_at' => now(),
                ]);
                app(AuditLogService::class)->record('Backups', AuditEvent::System, $error ? 'Restore failed' : 'Restored database', $name,
                    $error ? "Nothing was changed: $error" : "Safety copy {$safety->file} made first.", reason: $reason);
            });

            return (object) ['file' => $name, 'safety' => $safety->file, 'status' => $error ? BackupStatus::Failed : BackupStatus::Completed, 'error' => $error];
        });
    }

    /**
     * pg_dump to the backup folder, the USB copy, and the history row (+ audit entry).
     */
    private function dump(BackupType $type, ?string $note): object
    {
        @set_time_limit(0);
        $schedule = $this->schedule();
        $folder = rtrim($schedule->location, '\\/');
        $started = now();
        $file = $this->freeName('backup-'.$started->format('Ymd-Hi'), $folder);
        $path = $folder.DIRECTORY_SEPARATOR.$file;

        $error = null;
        if (! self::makeFolder($folder)) {
            $error = "The backup folder $folder cannot be created or written to. Check that the drive is connected.";
        } else {
            $result = $this->run('pg_dump', ['--format=custom', '--file='.$path]);
            if (! $result->successful() || ! is_file($path) || filesize($path) === 0) {
                $error = self::firstError($result->errorOutput()) ?? 'pg_dump did not write the file.';
                @unlink($path);
            }
        }

        $usbCopied = null;
        if ($error === null && $schedule->copy_to_usb && $type !== BackupType::BeforeRestore) {
            $usb = rtrim((string) $schedule->usb_location, '\\/');
            if (self::makeFolder($usb) && @copy($path, $usb.DIRECTORY_SEPARATOR.$file)) {
                $usbCopied = now();
            } else {
                $note = trim(($note ?? '').' USB copy failed: '.$usb.' is not connected or is full.');
            }
        }

        $size = $error === null ? filesize($path) : null;
        $id = DB::transaction(function () use ($type, $file, $folder, $size, $error, $started, $usbCopied, $note) {
            $actor = $type === BackupType::Automatic ? null : auth()->id();
            $id = Procedure::call('backup_add', [
                'actor' => $actor, 'file_name' => $file, 'folder' => $folder, 'type' => $type,
                'status' => $error !== null ? 'failed' : 'completed', 'size_bytes' => $size,
                'started_at' => $started, 'finished_at' => $error !== null ? null : now(), 'usb_copied_at' => $usbCopied,
                'error' => $error, 'note' => $note, 'id' => null,
            ])->p_id;
            if ($type !== BackupType::BeforeRestore) {
                $action = ($type === BackupType::Automatic ? 'Automatic backup' : 'Manual backup').($error ? ' failed' : '');
                app(AuditLogService::class)->record('Backups', AuditEvent::System, $action, $file,
                    $error ?? round($size / 1048576, 1).' MB', reason: $type === BackupType::Manual ? $note : null, bySystem: $actor === null);
            }

            return $id;
        });

        if ($type === BackupType::Automatic && $error === null) {
            $this->prune($schedule->keep);
        }

        return $this->find($id);
    }

    /**
     * Removes the automatic backups beyond the newest $keep good ones (files and rows).
     */
    private function prune(int $keep): void
    {
        $old = $this->backups()->where('type', BackupType::Automatic)->where('status', BackupStatus::Completed)->slice($keep);
        foreach ($old as $backup) {
            DB::transaction(fn () => Procedure::call('backup_delete', ['actor' => null, 'id' => $backup->id]));
            if (is_file($backup->path)) {
                @unlink($backup->path);
            }
        }
    }

    /**
     * Refuses a file that is not a pg_dump archive of an OkayNAuto database of this version or later.
     */
    private function checkArchive(string $path): void
    {
        $list = $this->run('pg_restore', ['--list', $path], database: false);
        if (! $list->successful()) {
            throw ValidationException::withMessages(['backup_file' => 'This is not an OkayNAuto backup file (made by Back up now or the daily backup).']);
        }
        foreach (self::MARKERS as $marker) {
            if (! str_contains($list->output(), $marker)) {
                throw ValidationException::withMessages(['backup_file' => 'This backup is from another database or an older version of OkayNAuto, so it cannot be restored here.']);
            }
        }
    }

    /**
     * Runs pg_dump or pg_restore against the store's database as the owner of the
     * tables. The password goes in the environment, never on the command line.
     *
     * The program gets the whole system environment (getenv()). Under the web
     * server (php artisan serve) a child process would otherwise get only
     * $_SERVER + $_ENV, which lack SYSTEMROOT, PATH and TEMP: on Windows pg_dump
     * then cannot open a network connection and fails with an empty
     * "pg_dump: error:" (Back up now failed in the browser, not in artisan).
     *
     * @param  array<int, string>  $arguments
     * @param  array<string, string>  $env
     */
    private function run(string $tool, array $arguments, array $env = [], bool $database = true): ProcessResult
    {
        $db = config('database.connections.pgsql_owner');
        $connect = $database
            ? ['--host='.$db['host'], '--port='.$db['port'], '--username='.$db['username'], '--dbname='.$db['database'], '--no-password']
            : [];

        return Process::forever()
            ->env(['PGPASSWORD' => (string) $db['password'], 'PGCONNECT_TIMEOUT' => '10', 'PGTZ' => (string) config('app.timezone')] + $env + getenv())
            ->run([self::tool($tool), ...$connect, ...$arguments]);
    }

    /**
     * Full path of a PostgreSQL program: PG_BIN in .env, else the newest
     * PostgreSQL in Program Files (Windows), else the PATH.
     */
    public static function tool(string $name): string
    {
        $exe = $name.(PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
        $bin = config('okaynauto.pg_bin');
        if ($bin) {
            return rtrim($bin, '\\/').DIRECTORY_SEPARATOR.$exe;
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $found = glob('C:\\Program Files\\PostgreSQL\\*\\bin\\'.$exe) ?: [];
            usort($found, fn ($a, $b) => version_compare(basename(dirname($b, 2)), basename(dirname($a, 2))));
            if ($found) {
                return $found[0];
            }
        }

        return $exe;
    }

    /**
     * Only one backup or restore at a time.
     *
     * @template T
     *
     * @param  callable(): T  $work
     * @return T
     */
    private function exclusively(callable $work): mixed
    {
        $lock = Cache::lock('okaynauto-backup', 3600);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['form' => 'A backup or restore is already running. Try again in a minute.']);
        }
        try {
            return $work();
        } finally {
            $lock->release();
        }
    }

    /** "backup-20261214-1510.dump", or "…-2.dump" when that name is taken (two backups in one minute). */
    private function freeName(string $base, string $folder): string
    {
        $taken = DB::table('backups')->where('file_name', 'like', $base.'%')->pluck('file_name')->all();
        for ($n = 1; ; $n++) {
            $name = $base.($n > 1 ? "-$n" : '').'.dump';
            if (! in_array($name, $taken, true) && ! file_exists($folder.DIRECTORY_SEPARATOR.$name)) {
                return $name;
            }
        }
    }

    /** Whether the automatic backup already ran today at or after its time. */
    private function ranToday(object $schedule): bool
    {
        return DB::table('backups')->where('type', BackupType::Automatic->value)
            ->where('started_at', '>=', today()->setTimeFromTimeString($schedule->time))->exists();
    }

    private static function makeFolder(string $folder): bool
    {
        if ($folder === '') {
            return false;
        }

        return (is_dir($folder) || @mkdir($folder, 0775, true)) && is_writable($folder);
    }

    /** Where backups go when the schedule names no folder: storage/app/backups. */
    public static function defaultFolder(): string
    {
        return str_replace('/', DIRECTORY_SEPARATOR, storage_path('app/backups'));
    }

    /** The first error line pg_dump or pg_restore printed, without its program name. */
    private static function firstError(string $output): ?string
    {
        foreach (preg_split('/\R/', $output) as $line) {
            // An empty message ("pg_dump: error:" alone) is no reason; keep looking.
            if (preg_match('/(?:error|fatal):\s*(.+)$/i', $line, $m) && trim($m[1]) !== '') {
                return mb_substr(trim($m[1]), 0, 480);
            }
        }
        $output = trim($output);

        return $output === '' ? null : mb_substr($output, 0, 480);
    }

    /**
     * Backup history rows, newest first.
     *
     * @return array<int, array<string, mixed>>
     */
    private function backupRows(): array
    {
        $location = DB::table('backup_schedule')->where('id', 1)->value('location') ?? self::defaultFolder();

        return DB::table('backups')->leftJoin('users', 'users.id', '=', 'backups.created_by')
            ->orderByDesc('backups.started_at')->orderByDesc('backups.id')
            ->select('backups.*', 'users.name as created_by_name')
            ->get()->map(fn ($b) => [
                'id' => $b->id, 'file' => $b->file_name, 'created_at' => self::minute($b->started_at),
                'type' => BackupType::from($b->type), 'status' => BackupStatus::from($b->status),
                'size_mb' => $b->size_bytes === null ? null : round($b->size_bytes / 1024 / 1024, 1),
                'created_by' => $b->created_by_name ?? 'System', 'error' => $b->error, 'note' => $b->note,
                'duration' => self::duration($b->started_at, $b->finished_at),
                'folder' => $b->folder ?? $location,
                'path' => rtrim($b->folder ?? $location, '\\/').DIRECTORY_SEPARATOR.$b->file_name,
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
