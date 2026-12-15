<?php

namespace Tests\Feature\Database;

use App\Services\Admin\BackupService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 5 structure: the Backup & Restore screen reads its history and
 * schedule from the database, and the tables refuse impossible rows.
 */
class BackupTablesTest extends TestCase
{
    public function test_the_backup_screen_reads_the_database(): void
    {
        $this->asFixtures(fn () => DB::table('backups')->insert([
            'file_name' => 'backup-20261207-1900.dump', 'type' => 'automatic', 'status' => 'completed',
            'size_bytes' => 47 * 1024 * 1024, 'started_at' => '2026-12-07 19:00:00', 'finished_at' => '2026-12-07 19:00:41',
        ]));
        $this->asFixtures(fn () => DB::table('backup_schedule')->update(['run_at' => '20:30', 'keep' => 30]));

        $this->get('/admin/backups')->assertOk()
            ->assertSeeInOrder(['backup-20261207-1900.dump', 'backup-20261206-1900.dump'])
            ->assertSee('Undo a price import with wrong costs.')
            ->assertSee('1 min 12 s');

        $schedule = app(BackupService::class)->schedule();
        $this->assertSame('20:30', $schedule->time);
        $this->assertSame(30, $schedule->keep);
        $this->assertSame('Store Owner', $schedule->updated_by);
    }

    public function test_a_failed_backup_needs_its_error_and_there_is_one_schedule(): void
    {
        $this->assertRefused(fn () => $this->asFixtures(fn () => DB::table('backups')->insert([
            'file_name' => 'x.dump', 'type' => 'manual', 'status' => 'failed', 'started_at' => now(),
        ])));
        $this->assertRefused(fn () => $this->asFixtures(fn () => DB::table('backups')->insert([
            'file_name' => 'y.dump', 'type' => 'weekly', 'status' => 'completed', 'size_bytes' => 1, 'started_at' => now(), 'finished_at' => now(),
        ])));
        $this->assertRefused(fn () => $this->asFixtures(fn () => DB::table('backup_schedule')->insert(['id' => 2, 'location' => 'D:\\'])));
    }

    public function test_a_product_has_at_most_one_open_stock_alert(): void
    {
        $this->asFixtures(fn () => DB::table('stock_alerts')->insert(['product_id' => 1, 'stock' => 3, 'low_stock_level' => 5]));
        $this->assertRefused(fn () => $this->asFixtures(fn () => DB::table('stock_alerts')->insert(['product_id' => 1, 'stock' => 2, 'low_stock_level' => 5])));

        $this->asFixtures(fn () => DB::table('stock_alerts')->where('product_id', 1)->update(['resolved_at' => now()]));
        $this->asFixtures(fn () => DB::table('stock_alerts')->insert(['product_id' => 1, 'stock' => 2, 'low_stock_level' => 5]));
        $this->assertSame(2, DB::table('stock_alerts')->where('product_id', 1)->count());
    }

    private function assertRefused(callable $insert): void
    {
        DB::beginTransaction();
        try {
            $insert();
            $this->fail('The database accepted a row it should refuse.');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        } finally {
            DB::rollBack();
        }
    }
}
