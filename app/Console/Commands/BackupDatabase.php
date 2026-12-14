<?php

namespace App\Console\Commands;

use App\Enums\BackupStatus;
use App\Enums\BackupType;
use App\Enums\Role;
use App\Http\Middleware\UseDatabaseRole;
use App\Services\Admin\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * The daily automatic backup (Backup & Restore > schedule). The scheduler runs it
 * every minute (routes/console.php); it backs up only once the schedule's time has
 * come and today's automatic backup has not run yet.
 *
 *   php artisan okaynauto:backup          the daily backup, if it is due
 *   php artisan okaynauto:backup --now    an automatic backup now
 */
class BackupDatabase extends Command
{
    protected $signature = 'okaynauto:backup {--now : Back up now, even if it is not due}';

    protected $description = 'Make the daily automatic database backup when it is due';

    public function handle(BackupService $backups): int
    {
        // The history is written through the owner's procedures, as on the website.
        DB::statement('SET ROLE '.UseDatabaseRole::ROLES[Role::Owner->value]);

        $backup = $this->option('now') ? $backups->backUp(BackupType::Automatic) : $backups->backUpIfDue();
        if ($backup === null) {
            return self::SUCCESS;
        }
        if ($backup->status === BackupStatus::Failed) {
            $this->error("Backup failed: {$backup->error}");

            return self::FAILURE;
        }
        $this->info("Backed up to {$backup->path} ({$backup->size_mb} MB).");

        return self::SUCCESS;
    }
}
