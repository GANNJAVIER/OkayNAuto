<?php

namespace Tests\Feature\Database;

use App\Services\Admin\BackupService;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * High availability monitoring (migration …000700): replication_status() and
 * the Standby database panel on Backup & Restore. The standby itself (laptop B)
 * is set up by hand (docs/HIGH-AVAILABILITY.md); replication is server-wide, so
 * whether a standby shows here depends on whether laptop B is on.
 */
class HighAvailabilityTest extends TestCase
{
    public function test_the_status_function_is_the_owner_s_and_reports_this_database_as_primary(): void
    {
        $this->assertSame('primary', DB::selectOne('SELECT server_role FROM replication_status() LIMIT 1')->server_role);

        foreach (['okn_owner' => true, 'okn_readonly' => true, 'okn_cashier' => false, 'okn_inventory_billing' => false] as $role => $allowed) {
            $this->assertSame($allowed, (bool) DB::selectOne("SELECT has_function_privilege(?, 'replication_status()', 'EXECUTE') AS ok", [$role])->ok, $role);
        }
        $this->assertFalse((bool) DB::selectOne("SELECT has_function_privilege('public', 'replication_status()', 'EXECUTE') AS ok")->ok);
    }

    /**
     * One request per state: the route keeps its controller (and so its service) between requests in a test.
     *
     * @return array<string, array{0: string, 1: array<int, array<string, mixed>>, 2: array<int, string>}>
     */
    public static function states(): array
    {
        $streaming = ['address' => '192.168.254.151', 'slot' => 'laptop_b', 'state' => 'streaming', 'behind_kb' => 0.0,
            'lag_seconds' => 0.12, 'last_reply' => '2026-12-14 16:40:00', 'healthy' => true];
        $gone = ['address' => null, 'slot' => 'laptop_b', 'state' => 'not connected', 'behind_kb' => null,
            'lag_seconds' => null, 'last_reply' => null, 'healthy' => false];

        return [
            'standby streaming' => ['primary', [$streaming], ['Standby database', '192.168.254.151', '0.0 KB behind', 'Streaming']],
            'standby not connected' => ['primary', [$gone], ['Standby computer', 'Not receiving updates', 'Not connected']],
            'no standby' => ['primary', [], ['No standby computer is set up']],
            'website on the standby' => ['standby', [], ['it can show data but not save']],
        ];
    }

    #[DataProvider('states')]
    public function test_the_panel_shows_each_standby_and_warns_when_none_is_streaming(string $role, array $standbys, array $see): void
    {
        $this->fakeReplication($role, array_map(fn (array $standby) => (object) $standby, $standbys));

        $this->get('/admin/backups')->assertOk()->assertSeeInOrder($see, false);
    }

    /** Swaps in BackupService with a fixed replication status. */
    private function fakeReplication(string $role, array $standbys): void
    {
        $this->app->instance(BackupService::class, new class($role, $standbys) extends BackupService
        {
            public function __construct(private string $fakeRole, private array $fakeStandbys) {}

            public function replication(): object
            {
                return (object) ['role' => $this->fakeRole, 'address' => '192.168.254.157', 'standbys' => collect($this->fakeStandbys)];
            }
        });
    }
}
