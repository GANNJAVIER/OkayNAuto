<?php

namespace Tests\Feature\Database;

use App\Services\Admin\BackupService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

/**
 * Backup & Restore for real: Back up now runs pg_dump on the test database into
 * a temporary folder; restores check the file with pg_restore --list for real,
 * while the restore itself (pg_restore --clean) is faked, because it would wait
 * on the test's own open transaction. A real restore of the 1,000,000-receipt
 * database was checked by hand (about 30 s).
 */
class BackupRestoreTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'okaynauto-backups-'.getmypid();
        File::ensureDirectoryExists($this->folder);
        $this->asFixtures(fn () => DB::table('backup_schedule')->update(['location' => $this->folder, 'copy_to_usb' => false]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_back_up_now_writes_a_pg_dump_file_and_records_it(): void
    {
        $this->post('/admin/backups', ['note' => 'Before year-end count'])
            ->assertRedirect(route('admin.backups.index'))->assertSessionHas('success');

        $backup = DB::table('backups')->orderByDesc('id')->first();
        $this->assertSame(['manual', 'completed', $this->folder, 'Before year-end count', 1],
            [$backup->type, $backup->status, $backup->folder, $backup->note, $backup->created_by]);
        $path = $this->folder.DIRECTORY_SEPARATOR.$backup->file_name;
        $this->assertFileExists($path);
        $this->assertSame(filesize($path), (int) $backup->size_bytes);
        $this->assertSame('PGDMP', file_get_contents($path, length: 5), 'a pg_dump custom-format archive');
        $this->assertDatabaseHas('audit_logs', ['module' => 'Backups', 'action' => 'Manual backup', 'reference' => $backup->file_name, 'reason' => 'Before year-end count']);

        $this->get('/admin/backups')->assertSeeInOrder([$backup->file_name, 'Newest']);
        $this->get("/admin/backups/{$backup->id}/download")->assertOk()->assertDownload($backup->file_name);
    }

    public function test_a_failed_backup_is_kept_with_its_reason(): void
    {
        Process::fake(['*pg_dump*' => Process::result(errorOutput: "pg_dump: error: connection to server failed: FATAL:  password authentication failed\n", exitCode: 1)]);

        $this->post('/admin/backups')
            ->assertSessionHas('error', 'The backup failed: connection to server failed: FATAL:  password authentication failed');
        $this->assertDatabaseHas('backups', ['type' => 'manual', 'status' => 'failed', 'error' => 'connection to server failed: FATAL:  password authentication failed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Manual backup failed']);
    }

    public function test_restore_makes_a_safety_copy_restores_in_one_transaction_and_keeps_the_history(): void
    {
        $this->post('/admin/backups');
        $backup = DB::table('backups')->orderByDesc('id')->first();
        $history = DB::table('backups')->count();
        Process::fake(['*pg_restore*--clean*' => Process::result()]);

        $this->post("/admin/backups/{$backup->id}/restore", ['confirmation' => 'RESTORE', 'reason' => 'Wrong prices imported'])
            ->assertRedirect(route('admin.backups.index'))->assertSessionHas('success');

        Process::assertRan(fn ($process) => str_contains($process->command[0] ?? '', 'pg_restore')
            && in_array('--single-transaction', $process->command, true) && in_array('--clean', $process->command, true)
            && end($process->command) === $this->folder.DIRECTORY_SEPARATOR.$backup->file_name);

        $safety = DB::table('backups')->where('type', 'before_restore')->orderByDesc('id')->first();
        $this->assertSame('completed', $safety->status);
        $this->assertSame($history + 1, DB::table('backups')->count(), 'the history is kept, plus the safety copy');
        $this->assertDatabaseHas('backup_restores', [
            'backup_id' => $backup->id, 'file_name' => $backup->file_name, 'safety_backup_id' => $safety->id,
            'status' => 'completed', 'reason' => 'Wrong prices imported', 'restored_by' => 1,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Restored database', 'reference' => $backup->file_name,
            'description' => "Safety copy {$safety->file_name} made first."]);
    }

    public function test_a_failed_restore_changes_nothing_and_says_why(): void
    {
        $this->post('/admin/backups');
        $backup = DB::table('backups')->orderByDesc('id')->first();
        Process::fake(['*pg_restore*--clean*' => Process::result(
            errorOutput: "pg_restore: error: could not execute query: ERROR:  canceling statement due to lock timeout\n", exitCode: 1)]);

        $this->post("/admin/backups/{$backup->id}/restore", ['confirmation' => 'RESTORE', 'reason' => 'Test'])
            ->assertSessionHas('error', "The restore of {$backup->file_name} failed and nothing was changed: could not execute query: ERROR:  canceling statement due to lock timeout");
        $this->assertDatabaseHas('backup_restores', ['backup_id' => $backup->id, 'status' => 'failed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Restore failed', 'reference' => $backup->file_name]);
    }

    public function test_an_uploaded_backup_is_checked_before_anything_changes(): void
    {
        $this->post('/admin/backups');
        $backup = DB::table('backups')->orderByDesc('id')->first();
        $copy = $this->folder.DIRECTORY_SEPARATOR.'from-usb.dump';
        copy($this->folder.DIRECTORY_SEPARATOR.$backup->file_name, $copy);
        Process::fake(['*pg_restore*--clean*' => Process::result()]);

        $this->post('/admin/backups/upload', [
            'backup_file' => new UploadedFile($copy, 'from-usb.dump', null, null, true),
            'upload_confirmation' => 'RESTORE', 'upload_reason' => 'Server disk replaced',
        ])->assertSessionHas('success');
        $this->assertDatabaseHas('backup_restores', ['backup_id' => null, 'file_name' => 'from-usb.dump', 'status' => 'completed']);

        // Another database's backup is refused: here, a copy without the sales table.
        $other = $this->folder.DIRECTORY_SEPARATOR.'other.dump';
        $db = config('database.connections.pgsql_owner');
        Process::env(['PGPASSWORD' => $db['password']])->run([BackupService::tool('pg_dump'), '--format=custom', '--table=settings',
            '--file='.$other, '--host='.$db['host'], '--username='.$db['username'], '--dbname='.$db['database'], '--no-password']);
        $this->assertFileExists($other);
        $this->post('/admin/backups/upload', [
            'backup_file' => new UploadedFile($other, 'other.dump', null, null, true),
            'upload_confirmation' => 'RESTORE', 'upload_reason' => 'x',
        ])->assertSessionHasErrors(['backup_file' => 'This backup is from another database or an older version of OkayNAuto, so it cannot be restored here.']);
    }

    public function test_schedule_saves_through_its_procedure_and_checks_the_folder(): void
    {
        $this->put('/admin/backups/schedule', ['enabled' => '1', 'time' => '21:30', 'keep' => 7, 'location' => $this->folder.'\\daily', 'copy_to_usb' => '0'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Backup schedule saved.');
        $this->assertDatabaseHas('backup_schedule', ['id' => 1, 'run_at' => '21:30:00', 'keep' => 7, 'location' => $this->folder.'\\daily', 'updated_by' => 1]);
        $this->assertDirectoryExists($this->folder.'\\daily');
        $this->assertDatabaseHas('audit_logs', ['action' => 'Changed the backup schedule']);

        // A folder under a file cannot be created (like a drive that is not connected).
        $file = $this->folder.DIRECTORY_SEPARATOR.'a-file';
        touch($file);
        $this->put('/admin/backups/schedule', ['enabled' => '1', 'time' => '21:30', 'keep' => 7, 'location' => $file.'\\sub', 'copy_to_usb' => '0'])
            ->assertSessionHasErrors(['location' => 'This folder cannot be created. Check that the drive is connected.']);
    }

    public function test_the_daily_backup_runs_once_when_due_and_keeps_the_newest(): void
    {
        $this->asFixtures(fn () => DB::table('backup_schedule')->update(['enabled' => true, 'run_at' => '00:00', 'keep' => 3]));
        $before = DB::table('backups')->where('type', 'automatic')->where('status', 'completed')->count();
        $this->assertSame(6, $before, 'six sample automatic backups');

        $this->artisan('okaynauto:backup')->assertSuccessful();
        $this->artisan('okaynauto:backup')->assertSuccessful(); // not due again today

        $automatic = DB::table('backups')->where('type', 'automatic')->where('status', 'completed')->orderByDesc('started_at')->get();
        $this->assertCount(3, $automatic, 'only the newest 3 are kept');
        $this->assertSame(today()->toDateString(), substr($automatic[0]->started_at, 0, 10));
        $this->assertNull($automatic[0]->created_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Automatic backup', 'user_id' => null, 'reference' => $automatic[0]->file_name]);
    }

    public function test_backup_history_is_written_only_by_the_owner_s_procedures(): void
    {
        foreach (['backup_add(bigint, text, text, text, text, bigint, timestamp, timestamp, timestamp, text, text, bigint)',
            'backup_delete(bigint, bigint)', 'backup_history_keep(bigint, jsonb, jsonb, jsonb)'] as $routine) {
            $this->assertTrue((bool) DB::selectOne("SELECT has_function_privilege('okn_owner', ?, 'EXECUTE') AS ok", [$routine])->ok);
            $this->assertFalse((bool) DB::selectOne("SELECT has_function_privilege('okn_cashier', ?, 'EXECUTE') AS ok", [$routine])->ok);
        }
        $this->assertFalse((bool) DB::selectOne("SELECT has_table_privilege('okn_owner', 'backups', 'INSERT') AS ok")->ok);

        // The newest good backup cannot be deleted, even by calling the procedure.
        $this->delete('/admin/backups/10')->assertSessionHas('error');
        $this->actingAs($this->user('maricel'))->get('/admin/backups')->assertForbidden();
    }
}
