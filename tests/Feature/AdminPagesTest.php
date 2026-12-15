<?php

namespace Tests\Feature;

use App\Enums\PermissionLevel;
use App\Enums\Role;
use App\Services\Admin\AuditLogService;
use App\Services\Admin\RoleService;
use App\Services\Admin\SettingService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Administration: Roles & Permissions, Audit Trail, Backup & Restore and
 * Settings. Roles and Settings save to the database (Phase 0); backups are
 * still frontend-first. Users has its own UserPagesTest.
 */
class AdminPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function screens(): array
    {
        return [
            'users' => ['/admin/users', 'Users'],
            'roles' => ['/admin/roles', 'Permission matrix'],
            'audit' => ['/admin/audit-logs', 'Voids &amp; rejections'],
            'backups' => ['/admin/backups', 'Automatic backups'],
            'settings' => ['/admin/settings', 'Store information'],
        ];
    }

    #[DataProvider('screens')]
    public function test_every_administration_screen_renders_and_is_in_the_sidebar(string $uri, string $text): void
    {
        $this->get($uri)->assertOk()->assertSee($text, false)->assertDontSee('This screen is not built yet')
            ->assertSee(url($uri));
    }

    // ---- Roles & permissions -------------------------------------------

    public function test_roles_page_shows_cards_and_matrix(): void
    {
        $this->get('/admin/roles')
            ->assertSeeInOrder(['Owner / Admin', 'Always has full access', 'Cashier / Sales', '2 with owner approval', 'Inventory / Billing'])
            ->assertSeeInOrder(['Permission matrix', 'Sales', 'Give discounts', 'Owner approval', 'Administration'])
            ->assertSee('Maricel Dela Cruz')
            ->assertSee('(+1 inactive)');

        $this->get('/admin/roles?preview=error')->assertSee("couldn't load the roles and permissions", false);
    }

    public function test_role_edit_form(): void
    {
        $this->get('/admin/roles/cashier/edit')->assertOk()
            ->assertSeeInOrder(['Edit Cashier / Sales permissions', 'Default', 'Access'])
            ->assertSee('name="permissions[sales_discount]"', false)
            ->assertSee('Owner only')
            ->assertSee('Reset to defaults')->assertDontSee('Reset to defaults (', false);

        $this->get('/admin/roles/owner/edit')->assertNotFound();
        $this->get('/admin/roles/manager/edit')->assertNotFound();
    }

    public function test_role_update_validates_levels_and_owner_only_permissions(): void
    {
        $valid = $this->permissionLevels();

        $this->from('/admin/roles/cashier/edit')
            ->put('/admin/roles/cashier', ['permissions' => ['inventory_costs' => 'allowed', 'sales_record' => 'maybe'] + $valid])
            ->assertRedirect('/admin/roles/cashier/edit')
            ->assertSessionHasErrors(['permissions.inventory_costs', 'permissions.sales_record']);

        $missing = $valid;
        unset($missing['sales_void']);
        $this->put('/admin/roles/cashier', ['permissions' => $missing])->assertSessionHasErrors(['permissions.sales_void']);

        $this->put('/admin/roles/cashier', ['permissions' => $valid])
            ->assertRedirect(route('admin.roles.index'))
            ->assertSessionHas('success', 'Permissions for Cashier / Sales saved. They apply at once.')
            ->assertSessionMissing('info');

        // Saved, and each change is in the audit trail.
        $roles = app(RoleService::class);
        $this->put('/admin/roles/cashier', ['permissions' => ['sales_discount' => 'allowed'] + $valid])->assertSessionHasNoErrors();
        $this->assertSame(PermissionLevel::Allowed, $roles->level(Role::Cashier, 'sales_discount'));
        $this->assertDatabaseHas('audit_logs', ['module' => 'Roles', 'action' => 'Changed role permissions', 'reference' => 'Cashier / Sales', 'user_id' => 1]);

        $this->post('/admin/roles/cashier/reset')->assertRedirect(route('admin.roles.index'))->assertSessionHas('success');
        $this->assertSame(PermissionLevel::Approval, $roles->level(Role::Cashier, 'sales_discount'));
        $this->assertSame(PermissionLevel::Allowed, $roles->level(Role::Cashier, 'sales_returns'), 'returns within the return period need no approval');
        $this->assertDatabaseHas('audit_logs', ['module' => 'Roles', 'action' => 'Reset role permissions to defaults']);

        // The owner can do everything; owner-only permissions stay "No access" for others.
        $this->assertSame(PermissionLevel::Allowed, $roles->level(Role::Owner, 'admin_manage'));
        $this->assertSame(PermissionLevel::None, $roles->level(Role::InventoryBilling, 'inventory_costs'));
        $this->put('/admin/roles/owner', ['permissions' => $valid])->assertNotFound();
    }

    // ---- Audit trail ---------------------------------------------------

    public function test_audit_trail_lists_entries_by_day(): void
    {
        // 36 entries, 15 to a page, newest first.
        $this->get('/admin/audit-logs')
            ->assertSeeInOrder(['Monday, Dec 07, 2026', 'Cash sale with pending items', 'Credit sale', 'Sunday, Dec 06, 2026', 'Receipt reprint failed', 'Received delivery'])
            ->assertSee('System (automatic)')
            ->assertSee('Showing 1–15 of 36 entries')
            ->assertDontSee('PAY-0039');

        $this->get('/admin/audit-logs?page=2')
            ->assertSeeInOrder(['Sunday, Dec 06, 2026', 'Return', 'Rejected sale cancellation', 'Requested sale cancellation'])
            ->assertSee('PAY-0039')
            ->assertSee('Recorded against the wrong invoice.')
            ->assertSee('Showing 16–30 of 36 entries');
    }

    public function test_audit_trail_filters(): void
    {
        $this->get('/admin/audit-logs?user=4')
            ->assertSee('Showing entries by')
            ->assertSee('Prepared month-end statements')
            ->assertDontSee('Rejected sale cancellation');

        $this->get('/admin/audit-logs?user=system')->assertSee('Automatic backup')->assertDontSee('Cash sale');
        $this->get('/admin/audit-logs?event=voided')->assertSee('SR-0152')->assertDontSee('SR-0167');
        $this->get('/admin/audit-logs?module=Backups&from=2026-12-01&to=2026-12-03')
            ->assertSee('backup-20261203-1900.dump')->assertDontSee('backup-20261206-1900.dump');
        $this->get('/admin/audit-logs?q=nothing-matches')->assertSee('No entries match your filters');
        $this->get('/admin/audit-logs?preview=empty')->assertSee('No audit entries yet');
        $this->get('/admin/audit-logs?preview=error')->assertSee("couldn't load the audit trail", false);
    }

    public function test_audit_entry_page(): void
    {
        $this->get('/admin/audit-logs/11')->assertOk()
            ->assertSeeInOrder(['Voided supplier payment', 'Details', 'Store Owner', 'PAY-0039'])
            ->assertSeeInOrder(['Reason given', 'Recorded against the wrong invoice.'])
            ->assertSeeInOrder(['Changes', 'INV-B-8790 balance', '₱7,300.00', '₱12,300.00']);

        $this->get('/admin/audit-logs/22')->assertSeeInOrder(['Other entries for SR-0146', 'Requested sale cancellation']);
        $this->get('/admin/audit-logs/24')->assertSee('No field changes');
        $this->get('/admin/audit-logs/999')->assertNotFound();
    }

    public function test_audit_trail_has_no_write_routes(): void
    {
        $this->delete('/admin/audit-logs/11')->assertStatus(405);
        $this->put('/admin/audit-logs/11')->assertStatus(405);
    }

    public function test_audit_trail_exports_the_filtered_entries_as_csv_for_excel(): void
    {
        $response = $this->get('/admin/audit-logs/export?user=1&module=Settings');
        $response->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertDownload('audit-trail-2026-12-07.csv');

        $csv = $response->streamedContent();
        $expected = app(AuditLogService::class)->entries(['user' => '1', 'module' => 'Settings']);

        $this->assertStringStartsWith("\u{FEFF}Time,User,Role,Event,Module,", $csv);
        $this->assertStringEndsWith("\r\n", $csv);
        $this->assertSame($expected->count() + 1, substr_count($csv, "\r\n"));
        $this->assertStringContainsString('Changed security settings', $csv);
        $this->assertStringContainsString(',Lock account after failed sign-ins: 3 → 5; Session timeout: 15 minutes → 30 minutes,', $csv);
        $this->assertStringNotContainsString('Automatic backup', $csv);

        // The page's button keeps the filters.
        $this->get('/admin/audit-logs?user=1&module=Settings')
            ->assertSee(route('admin.audit-logs.export', ['user' => '1', 'module' => 'Settings']));
    }

    // ---- Backup & restore ----------------------------------------------

    public function test_backups_page(): void
    {
        // Failures of the last 7 days are announced at the top.
        $this->asFixtures(fn () => DB::table('backups')->insert(['file_name' => 'backup-recent.dump', 'type' => 'automatic',
            'status' => 'failed', 'error' => 'Backup drive D: was not connected.', 'started_at' => now()->subDay()]));

        $this->get('/admin/backups')->assertOk()
            ->assertSeeInOrder(['failed:', 'Backup drive D: was not connected.'], false)
            ->assertSeeInOrder(['Last good backup', 'Dec 06, 7:00 PM', 'Next automatic backup', now()->format('M d').', 7:00 PM'])
            ->assertSeeInOrder(['backup-20261206-1900.dump', 'Newest', 'backup-20261205-1900.dump'])
            ->assertSee('Not enough disk space')
            ->assertSee('Safety copy')
            ->assertSee('data-confirm-phrase="RESTORE"', false)
            ->assertSeeInOrder(['Restore history', 'Undo a price import with wrong costs.']);

        $this->get('/admin/backups?preview=empty')->assertSee('No backups yet')->assertSee('no good backup');
        $this->get('/admin/backups?preview=error')->assertSee("couldn't load the backups", false);
    }

    public function test_back_up_now_and_schedule(): void
    {
        // Making real backups and saving the schedule: BackupRestoreTest.
        $this->post('/admin/backups', ['note' => str_repeat('x', 201)])->assertSessionHasErrors(['note']);

        $this->put('/admin/backups/schedule', ['enabled' => '1', 'time' => '25:00', 'keep' => 1, 'location' => '', 'copy_to_usb' => '1'])
            ->assertSessionHasErrors(['time', 'keep', 'location', 'usb_location']);
    }

    public function test_restore_needs_the_word_and_a_reason(): void
    {
        $this->post('/admin/backups/10/restore', ['confirmation' => 'restore'])
            ->assertSessionHasErrors(['confirmation' => 'Type RESTORE in capital letters to confirm the restore.', 'reason']);
        // The sample backups are history rows only: their files do not exist.
        $this->post('/admin/backups/10/restore', ['confirmation' => 'RESTORE', 'reason' => 'Wrong prices imported'])
            ->assertSessionHasErrors(['form']);

        // Failed backups cannot be restored or downloaded.
        $this->post('/admin/backups/6/restore', ['confirmation' => 'RESTORE', 'reason' => 'x'])->assertSessionHas('error');
        $this->get('/admin/backups/6/download')->assertSessionHas('error');
        $this->get('/admin/backups/10/download')->assertSessionHas('error');
        $this->post('/admin/backups/99/restore')->assertNotFound();
    }

    public function test_restore_from_uploaded_file(): void
    {
        $this->post('/admin/backups/upload', [
            'backup_file' => UploadedFile::fake()->create('photo.png', 10),
            'upload_confirmation' => 'RESTORE',
        ])->assertSessionHasErrors(['backup_file', 'upload_reason']);

        // A file named .dump that is not a backup is refused before anything changes.
        $this->post('/admin/backups/upload', [
            'backup_file' => UploadedFile::fake()->create('backup-20261206-1900.dump', 2048),
            'upload_confirmation' => 'RESTORE', 'upload_reason' => 'Server disk replaced',
        ])->assertSessionHasErrors(['backup_file' => 'This is not an OkayNAuto backup file (made by Back up now or the daily backup).']);
    }

    public function test_newest_good_backup_cannot_be_deleted(): void
    {
        $this->delete('/admin/backups/10')->assertSessionHas('error');
        $this->delete('/admin/backups/4')->assertRedirect(route('admin.backups.index'))->assertSessionHas('success');
    }

    // ---- Settings ------------------------------------------------------

    public function test_settings_page_shows_every_section_with_config_values(): void
    {
        $this->get('/admin/settings')->assertOk()
            ->assertSeeInOrder(['Store information', 'Sales &amp; receipts', 'Pricing', 'Billing &amp; credit', 'Inventory', 'Security'], false)
            ->assertSee('value="'.e(config('okaynauto.store.name')).'"', false)
            ->assertSee('id="markup-30" value="30" autocomplete="off" checked', false)
            ->assertSee('November&#039;s statement is due Dec 7.', false)
            ->assertSee('name="max_failed_attempts" value="5"', false);
    }

    public function test_settings_validation_reopens_the_section(): void
    {
        $this->from('/admin/settings')
            ->put('/admin/settings/pricing', ['_section' => 'pricing', 'markup_rates' => ['10', '20'], 'default_markup' => '25'])
            ->assertRedirect('/admin/settings')
            ->assertSessionHasErrors(['default_markup' => 'The default markup must be one of the markups you chose.']);

        $html = $this->get('/admin/settings')->getContent();
        $this->assertMatchesRegularExpression('/class="tab-pane fade show active" id="pane-pricing"/', $html);

        $this->put('/admin/settings/receipts', ['receipt_paper' => 'A4', 'receipt_copies' => 9, 'vat_registered' => '1'])
            ->assertSessionHasErrors(['receipt_paper', 'receipt_copies', 'vat_rate']);
        $this->put('/admin/settings/store', ['store_name' => '', 'address' => 'x', 'contact' => 'y', 'tin' => '123'])
            ->assertSessionHasErrors(['store_name', 'tin']);
        $this->put('/admin/settings/security', ['min_password_length' => 4, 'max_failed_attempts' => 5, 'session_timeout' => 30, 'password_expiry_days' => 0])
            ->assertSessionHasErrors(['min_password_length']);
    }

    public function test_settings_are_saved_applied_and_audited(): void
    {
        $this->put('/admin/settings/billing', ['billing_due_days' => 10, 'default_credit_limit' => 25000])
            ->assertRedirect(route('admin.settings.index').'#billing')
            ->assertSessionHas('success', 'Billing & credit settings saved.')
            ->assertSessionMissing('info');

        // Saved (an unticked box is saved as off; unknown fields are ignored), shown, and used by the app.
        $billing = app(SettingService::class)->values('billing');
        $this->assertEquals(['billing_due_days' => 10, 'auto_credit_hold' => false], $billing);
        $this->get('/admin/settings')->assertSee('name="billing_due_days" value="10"', false);
        $this->assertSame(10, config('okaynauto.billing_due_days'));
        $this->assertDatabaseHas('audit_logs', ['module' => 'Settings', 'action' => 'Changed billing & credit settings', 'user_id' => 1]);
        $entry = app(AuditLogService::class)->entries(['module' => 'Settings'])->first();
        $this->assertSame([['Days to pay', '7', '10'], ['Automatic credit hold', 'Yes', 'No']],
            $entry->changes->map(fn ($c) => [$c->field, $c->old, $c->new])->all());

        $this->put('/admin/settings/pricing', ['markup_rates' => ['30', '10', '20'], 'default_markup' => '20'])->assertSessionHasNoErrors();
        $this->get('/inventory/products/create')->assertOk();
        $this->assertSame([10, 20, 30], config('okaynauto.markup_rates'));
        $this->assertSame(20, config('okaynauto.default_markup'));

        $this->put('/admin/settings/unknown', [])->assertNotFound();
    }

    /**
     * Every permission set to a valid level for the Cashier role.
     *
     * @return array<string, string>
     */
    private function permissionLevels(): array
    {
        return app(RoleService::class)->permissions()
            ->mapWithKeys(fn ($p) => [$p->key => $p->levels->cashier->value])->all();
    }
}
