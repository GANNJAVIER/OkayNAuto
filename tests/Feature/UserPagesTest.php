<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Administration > Users (frontend-first): screens render from sample data,
 * forms validate, account rules are checked, and write actions answer with
 * the "not connected" notice.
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
            ->assertSee('SR-0166')
            ->assertSee('Charged to account')
            ->assertSee('Discount approved by owner')
            ->assertSee('Rejected by owner')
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

    public function test_user_saves_are_pending(): void
    {
        $this->post('/admin/users', ['name' => 'Carlo Ramos', 'username' => 'carlo', 'role' => 'cashier', 'password' => 'secret123', 'password_confirmation' => 'secret123'])
            ->assertRedirect(route('admin.users.index'))
            ->assertSessionHas('success')
            ->assertSessionHas('info', 'This action is not connected to the database yet.');

        // Keeping your own username is fine.
        $this->put('/admin/users/2', ['name' => 'Maricel D. Cruz', 'username' => 'maricel', 'role' => 'inventory_billing'])
            ->assertRedirect(route('admin.users.show', 2))
            ->assertSessionHas('success');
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

        $this->patch('/admin/users/6/status')
            ->assertRedirect(route('admin.users.show', 6))
            ->assertSessionHas('success', 'Liza Mendoza reactivated. They can sign in again.');
    }

    public function test_unlock_and_reset_password(): void
    {
        $this->post('/admin/users/3/unlock')->assertRedirect(route('admin.users.show', 3))->assertSessionHas('success');
        $this->post('/admin/users/2/unlock')->assertSessionHas('error', "Maricel Dela Cruz's account is not locked.");

        $this->put('/admin/users/3/password', ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors(['password']);
        $this->put('/admin/users/3/password', ['password' => 'Temp2026x', 'password_confirmation' => 'Temp2026x', 'must_change_password' => '1'])
            ->assertRedirect(route('admin.users.show', 3))
            ->assertSessionHas('success', 'Temporary password set for Joel Bautista. Their account is unlocked too. Give it to them in person.');

        $this->put('/admin/users/6/password', ['password' => 'Temp2026x', 'password_confirmation' => 'Temp2026x'])
            ->assertSessionHas('error', 'Reactivate Liza Mendoza before resetting their password.');
    }

    public function test_sidebar_links_to_users(): void
    {
        $this->get('/admin/users')->assertSee(route('admin.users.index'));
    }
}
