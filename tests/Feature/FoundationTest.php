<?php

namespace Tests\Feature;

use App\Enums\AuditEvent;
use App\Services\Admin\AuditLogService;
use App\Services\Admin\SettingService;
use App\Support\DocumentNumber;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 0 (Foundation) rules that every later module relies on.
 */
class FoundationTest extends TestCase
{
    public function test_the_audit_trail_cannot_be_changed_or_deleted(): void
    {
        // Two locks: the website's database role has no UPDATE or DELETE on it at all,
        // and even the owner of the tables is stopped by the trigger.
        foreach (['pgsql' => 'permission denied for table audit_logs', 'pgsql_owner' => 'The audit trail cannot be changed or deleted.'] as $connection => $error) {
            foreach ([
                fn () => DB::connection($connection)->table('audit_logs')->where('id', 1)->update(['action' => 'Nothing happened']),
                fn () => DB::connection($connection)->table('audit_logs')->where('id', 1)->delete(),
            ] as $tamper) {
                try {
                    DB::connection($connection)->transaction($tamper);
                    $this->fail("The audit trail was changed through $connection.");
                } catch (QueryException $e) {
                    $this->assertStringContainsString($error, $e->getMessage());
                }
            }
        }
        $this->assertDatabaseHas('audit_logs', ['id' => 1, 'action' => 'Changed security settings']);
        $this->assertDatabaseCount('audit_logs', 36);
    }

    public function test_an_audit_entry_records_who_where_and_what_changed(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.168.1.11'])
            ->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/141.0 Safari/537.36')
            ->put('/admin/settings/inventory', ['low_stock_default' => 8, 'count_reminder_days' => 30])
            ->assertSessionHasNoErrors();

        $entry = app(AuditLogService::class)->entries()->first();
        $this->assertSame(['Store Owner', 'Settings', AuditEvent::Updated, 'Changed inventory settings', 'Inventory', '192.168.1.11', 'Chrome on Windows'],
            [$entry->user, $entry->module, $entry->event, $entry->action, $entry->reference, $entry->ip, $entry->device]);
        $this->assertSame([['Low-stock level', '5', '8']], $entry->changes->map(fn ($c) => [$c->field, $c->old, $c->new])->all());
        $this->get('/admin/audit-logs/'.$entry->id)->assertOk()->assertSee('Changed inventory settings')->assertSee('Low-stock level');

        // Saving without a change adds nothing.
        $this->put('/admin/settings/inventory', ['low_stock_default' => 8, 'count_reminder_days' => 30]);
        $this->assertDatabaseCount('audit_logs', 37);
    }

    public function test_document_numbers_never_repeat(): void
    {
        $this->assertSame('SR-0168', DocumentNumber::next('SR'), 'continues after the sample receipts');
        $this->assertSame('SR-0169', DocumentNumber::next('SR'));
        $this->assertSame('PO-0063', DocumentNumber::next('PO'));
        $this->assertSame('CM-0001', DocumentNumber::next('CM'), 'a new prefix starts at 1');

        // A save that fails gives its number back, so there are no gaps.
        try {
            DB::transaction(function () {
                DocumentNumber::next('SR');
                throw new \RuntimeException('The sale could not be saved.');
            });
        } catch (\RuntimeException) {
        }
        $this->assertSame('SR-0170', DocumentNumber::next('SR'));
    }

    public function test_saved_settings_apply_to_every_request(): void
    {
        app(SettingService::class)->save('security', ['session_timeout' => 15]);
        app(SettingService::class)->save('store', ['store_name' => 'FJP Auto Supply', 'branch' => 'Antipolo']);

        $this->withoutVite()->get('/dashboard')->assertOk()->assertSee('FJP Auto Supply');
        $this->assertSame(15, config('session.lifetime'), 'sign-out after 15 idle minutes');
        $this->assertSame('Antipolo', config('okaynauto.store.branch'));
    }

    public function test_the_signed_in_account_is_shown(): void
    {
        $this->actingAs($this->user('maricel'))->withoutVite()->get('/sales/create')->assertOk()
            ->assertSee('Maricel Dela Cruz')->assertSee('Cashier / Sales');
    }
}
