<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Services\Admin\AuditLogService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Administration > Users: screens render from the database, forms validate,
 * account rules are checked, and every change is saved and audited.
 */
class UserPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_user_list_shows_accounts_and_statuses(): void
    {
        $this->get('/admin/users')
            ->assertOk()
            ->assertSeeInOrder(['Active users', 'Locked', 'Must change password', 'Inactive'])
            ->assertSee('account was locked on', false)
            ->assertSeeInOrder(['Ana Reyes', 'Joel Bautista', 'Liza Mendoza', 'Maricel Dela Cruz', 'Paolo Garcia', 'Ramil Ocampo', 'Store Owner'])
            ->assertSee('@ana.reyes')
            ->assertSee('Never signed in')
            ->assertSee('Temporary password')
            ->assertSee('5 failed sign-ins')
            ->assertSee('Deactivate Paolo Garcia?')
            ->assertSee('Reactivate Liza Mendoza?')
            ->assertSee('Unlock Joel Bautista?')
            ->assertSee('Reset password');
    }

    public function test_user_list_filters(): void
    {
        $this->get('/admin/users?role=cashier')
            ->assertSee('Maricel Dela Cruz')
            ->assertDontSee('Ana Reyes');

        $this->get('/admin/users?status=inactive')
            ->assertSee('Liza Mendoza')
            ->assertDontSee('Paolo Garcia');

        $this->get('/admin/users?q=0919')->assertSee('Ana Reyes')->assertDontSee('Ramil Ocampo');
        $this->get('/admin/users?q=nobody')->assertSee('No users match your filters');
    }

    public function test_user_list_has_empty_and_error_states(): void
    {
        $this->get('/admin/users?preview=empty')->assertOk()->assertSee('No user accounts yet');
        $this->get('/admin/users?preview=error')->assertOk()->assertSee("couldn't load the users", false)->assertSee('Try again');
    }

    public function test_user_details_page(): void
    {
        $this->get('/admin/users/2')
            ->assertOk()
            ->assertSeeInOrder(['Maricel Dela Cruz', '@maricel', 'Cashier / Sales', 'Front counter PC'])
            ->assertSeeInOrder(['Activity', 'Sign-in history', 'Access'])
            // Activity is what the audit trail recorded for her.
            ->assertSeeInOrder(['Cash sale with pending items', 'SR-0167', 'Credit sale', 'SR-0166', 'Exchange', 'RT-0013'])
            ->assertSee('Requested sale cancellation')
            ->assertSee('Owner approval')
            ->assertSee('Set password');
    }

    public function test_locked_inactive_new_and_own_accounts(): void
    {
        $this->get('/admin/users/3')->assertOk()
            ->assertSee('Locked since')
            ->assertSee('Unlock account')
            ->assertSee('Wrong password')
            ->assertSee('Account locked');

        $this->get('/admin/users/6')->assertOk()
            ->assertSee('Resigned. Last working day Oct 31, 2026.')
            ->assertSee('Blocked (inactive)')
            ->assertSee('Reactivate')
            ->assertDontSee('Set password');

        $this->get('/admin/users/5')->assertOk()
            ->assertSee('temporary password', false)
            ->assertSee('No activity yet')
            ->assertSee('Never signed in');

        $this->get('/admin/users/1')->assertOk()
            ->assertSee('your account', false)
            ->assertDontSee('Deactivate Store Owner?');
    }

    public function test_unknown_user_is_not_found(): void
    {
        $this->get('/admin/users/99')->assertNotFound();
        $this->get('/admin/users/99/edit')->assertNotFound();
        $this->put('/admin/users/99/password', ['password' => 'x'])->assertNotFound();
    }

    public function test_create_and_edit_forms(): void
    {
        $this->get('/admin/users/create')->assertOk()
            ->assertSeeInOrder(['Account', 'Full name', 'Username', 'Role', 'Temporary password', 'What this role can do'])
            ->assertSee('Owner / Admin')
            ->assertSee('Inventory / Billing');

        $this->get('/admin/users/4/edit')->assertOk()
            ->assertSee('value="Ana Reyes"', false)
            ->assertSee('name="_method" value="PUT"', false)
            ->assertDontSee('Temporary password<span', false);

        // Own account: role cannot be changed.
        $this->get('/admin/users/1/edit')->assertOk()->assertSee('You cannot change the role of your own account.');
    }

    public function test_user_form_validation(): void
    {
        $this->post('/admin/users', ['username' => 'Maricel', 'email' => 'nope', 'role' => 'manager', 'password' => 'short', 'password_confirmation' => 'other'])
            ->assertSessionHasErrors(['name', 'username', 'email', 'role', 'password']);

        // Usernames must be unique.
        $this->post('/admin/users', ['name' => 'Another Maricel', 'username' => 'maricel', 'role' => 'cashier', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertSessionHasErrors(['username']);
    }

    public function test_users_are_saved_and_audited(): void
    {
        $this->post('/admin/users', ['name' => 'Carlo Ramos', 'username' => 'carlo', 'role' => 'cashier', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success', 'Account "carlo" created for Carlo Ramos. Give them the temporary password in person.')
            ->assertSessionMissing('info');

        $carlo = $this->user('carlo');
        $this->assertSame(Role::Cashier, $carlo->role);
        $this->assertTrue($carlo->must_change_password, 'a new account starts with a temporary password');
        $this->assertTrue(Hash::check('secret123', $carlo->password));
        $this->assertSame(1, DB::table('users')->where('username', 'carlo')->value('created_by'));
        $this->get('/admin/users')->assertSee('Carlo Ramos')->assertSee('@carlo');
        $this->assertDatabaseHas('audit_logs', ['module' => 'Users', 'action' => 'Created user account', 'reference' => 'carlo', 'user_id' => 1]);

        // Keeping your own username is fine; only real changes are recorded.
        $this->put('/admin/users/2', ['name' => 'Maricel D. Cruz', 'username' => 'maricel', 'role' => 'inventory_billing'])
            ->assertRedirect(route('admin.users.show', 2))
            ->assertSessionHas('success');
        $this->get('/admin/users/2')->assertSee('Maricel D. Cruz')->assertSee('Inventory / Billing');
        $entry = app(AuditLogService::class)->entries(['q' => 'Changed user account'])->first();
        $this->assertSame([['Full name', 'Maricel Dela Cruz', 'Maricel D. Cruz'], ['Role', 'Cashier / Sales', 'Inventory / Billing'], ['Phone', '0918-555-0121', null], ['Notes', 'Opening cashier, Mon–Sat.', null]],
            $entry->changes->map(fn ($c) => [$c->field, $c->old, $c->new])->all());
    }

    public function test_own_role_and_last_owner_are_protected(): void
    {
        $this->from('/admin/users/1/edit')
            ->put('/admin/users/1', ['name' => 'Store Owner', 'username' => 'owner', 'role' => 'cashier'])
            ->assertRedirect('/admin/users/1/edit')
            ->assertSessionHasErrors(['role']);

        $this->from('/admin/users/1')->patch('/admin/users/1/status', ['reason' => 'test'])
            ->assertRedirect('/admin/users/1')
            ->assertSessionHas('error', 'You cannot deactivate your own account.');
    }

    public function test_deactivate_needs_a_reason_and_reactivate_does_not(): void
    {
        $this->patch('/admin/users/7/status')->assertSessionHasErrors(['reason']);
        $this->patch('/admin/users/7/status', ['reason' => 'End of contract'])
            ->assertRedirect(route('admin.users.show', 7))
            ->assertSessionHas('success', 'Paolo Garcia deactivated. Their records are kept.');
        $this->assertDatabaseHas('users', ['id' => 7, 'status' => 'inactive', 'deactivation_reason' => 'End of contract', 'deactivated_by' => 1]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Deactivated user account', 'reference' => 'paolo', 'reason' => 'End of contract']);
        $this->signOut()->post('/login', ['username' => 'paolo', 'password' => DatabaseSeeder::SAMPLE_PASSWORD])
            ->assertSessionHasErrors(['username' => 'This account has been deactivated. Ask the owner to reactivate it.']);
        $this->actingAs($this->user('owner'));

        $this->patch('/admin/users/6/status')
            ->assertRedirect(route('admin.users.show', 6))
            ->assertSessionHas('success', 'Liza Mendoza reactivated. They can sign in again.');
        $this->assertDatabaseHas('users', ['id' => 6, 'status' => 'active', 'deactivation_reason' => null]);
    }

    public function test_unlock_and_reset_password(): void
    {
        $this->put('/admin/users/3/password', ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors(['password']);
        $this->put('/admin/users/3/password', ['password' => 'Temp2026x', 'password_confirmation' => 'Temp2026x', 'must_change_password' => '1'])
            ->assertRedirect(route('admin.users.show', 3))
            ->assertSessionHas('success', 'Temporary password set for Joel Bautista. Their account is unlocked too. Give it to them in person.');
        $this->assertDatabaseHas('users', ['id' => 3, 'status' => 'active', 'failed_attempts' => 0, 'must_change_password' => true]);
        $this->assertTrue(Hash::check('Temp2026x', $this->user('joel')->password));

        // Joel signs in with the temporary password and has to choose his own.
        $this->signOut()->post('/login', ['username' => 'joel', 'password' => 'Temp2026x'])->assertRedirect(route('account.password.edit'));
        // Back to the owner in a fresh session (auth.session would sign out a session that switches users).
        $this->signOut()->flushSession();
        $this->actingAs($this->user('owner'));

        // Unlock: only a locked account, and then the old password works again.
        $this->post('/admin/users/3/unlock')->assertSessionHas('error', "Joel Bautista's account is not locked.");
        $this->asFixtures(fn () => DB::table('users')->where('id', 2)->update(['status' => 'locked', 'failed_attempts' => 5, 'locked_at' => now()]));
        $this->post('/admin/users/2/unlock')->assertRedirect(route('admin.users.show', 2))
            ->assertSessionHas('success', "Maricel Dela Cruz's account unlocked. They can sign in with their current password.");
        $this->assertDatabaseHas('users', ['id' => 2, 'status' => 'active', 'failed_attempts' => 0]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Unlocked user account', 'reference' => 'maricel']);

        $this->put('/admin/users/6/password', ['password' => 'Temp2026x', 'password_confirmation' => 'Temp2026x'])
            ->assertSessionHas('error', 'Reactivate Liza Mendoza before resetting their password.');
    }

    public function test_sidebar_links_to_users(): void
    {
        $this->get('/admin/users')->assertSee(route('admin.users.index'));
    }
}
