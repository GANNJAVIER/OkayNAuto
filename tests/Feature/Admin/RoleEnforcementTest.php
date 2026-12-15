<?php

namespace Tests\Feature\Admin;

use App\Enums\PermissionLevel;
use App\Enums\Role;
use App\Services\Admin\RoleService;
use App\Support\Navigation;
use Illuminate\Support\Facades\DB;
use Tests\Feature\AccessibilityAndInputTest;
use Tests\TestCase;

/**
 * Phase 0 part 2: Roles & Permissions are enforced on pages, menus, buttons and
 * cost/profit figures. Sample accounts: maricel (Cashier / Sales) and ana.reyes
 * (Inventory / Billing), at the sample's levels (RolePermissionSeeder).
 */
class RoleEnforcementTest extends TestCase
{
    /** @return array<int, string> the sidebar's module labels for this account */
    private function menuFor(string $username): array
    {
        $this->actingAs($this->user($username));

        return array_column(Navigation::visible(), 'label');
    }

    private function setLevel(Role $role, string $permission, PermissionLevel $level): void
    {
        $roles = app(RoleService::class);
        $levels = $roles->permissions()->mapWithKeys(fn ($p) => [$p->key => $p->levels->{$role->value}->value])->all();
        $roles->save($role, [$permission => $level->value] + $levels);
        $this->app->forgetScopedInstances();
    }

    public function test_each_role_sees_only_its_menu(): void
    {
        $this->assertSame(['Dashboard', 'Inventory', 'Purchasing', 'Suppliers', 'Sales', 'Customers & Billing', 'Reports', 'Administration'], $this->menuFor('owner'));
        // The cashier corrects customer payments (client decision), so sees Customers & Billing.
        $this->assertSame(['Dashboard', 'Inventory', 'Sales', 'Customers & Billing'], $this->menuFor('maricel'));
        // The inventory role has no customers and billing (client decision, Dec 2026).
        $this->assertSame(['Dashboard', 'Inventory', 'Purchasing', 'Suppliers', 'Reports'], $this->menuFor('ana.reyes'));

        // Inside a module, only the links the role may open: purchase orders are
        // read by Inventory / Billing (they receive the deliveries).
        $this->actingAs($this->user('maricel'))->withoutVite()->get('/dashboard')->assertOk()
            ->assertSee('Returns &amp; Exchanges', false)->assertDontSee('Administration')->assertDontSee('Stock value');
    }

    public function test_every_screen_opens_or_says_no_access_for_every_role(): void
    {
        foreach (['maricel', 'ana.reyes'] as $username) {
            $this->actingAs($this->user($username));
            foreach (array_diff(AccessibilityAndInputTest::SCREENS, ['/login']) as $uri) {
                $status = $this->withoutVite()->get($uri)->getStatusCode();
                $this->assertContains($status, [200, 403], "$username $uri");
            }
        }
    }

    public function test_a_role_cannot_open_pages_it_has_no_access_to(): void
    {
        $this->actingAs($this->user('maricel'));
        foreach (['/admin/users', '/admin/settings', '/reports', '/reports/sales', '/purchasing/purchase-orders', '/purchasing/deliveries/create',
            '/suppliers', '/suppliers/payables', '/billing/statements', '/billing/customers/create', '/billing/payments/create', '/inventory/products/create', '/inventory/products/1/edit'] as $uri) {
            $this->withoutVite()->get($uri)->assertForbidden();
        }
        foreach (['/dashboard', '/sales', '/sales/create', '/sales/returns/create', '/inventory/products', '/inventory/products/1', '/inventory/stock-counts', '/billing/customers', '/billing/payments', '/billing/payments/48'] as $uri) {
            $this->withoutVite()->get($uri)->assertOk();
        }

        $this->actingAs($this->user('ana.reyes'));
        foreach (['/sales', '/sales/create', '/admin/audit-logs', '/purchasing/purchase-orders/create', '/inventory/products/create',
            '/billing/customers', '/billing/customers/2', '/billing/payments', '/billing/payments/create', '/billing/statements',
            '/reports/receivables', '/reports/billing', '/reports/receivables/export?report=balances',
            '/suppliers/create', '/suppliers/1/edit'] as $uri) {
            $this->withoutVite()->get($uri)->assertForbidden();
        }
        foreach (['/purchasing/purchase-orders', '/purchasing/deliveries/create', '/purchasing/supplier-returns', '/suppliers', '/suppliers/1',
            '/suppliers/payables', '/reports/sales', '/inventory/stock-counts/create'] as $uri) {
            $this->withoutVite()->get($uri)->assertOk();
        }
    }

    public function test_actions_are_refused_too_not_only_pages(): void
    {
        // Approving a cancellation is the owner's; requesting one is the cashier's (with approval).
        $this->actingAs($this->user('maricel'));
        $this->post('/sales/165/cancellation/approve')->assertForbidden();
        $this->post('/sales/165/cancellation/reject', ['reason' => 'No'])->assertForbidden();
        $this->post('/admin/users/3/unlock')->assertForbidden();
        $this->assertNotNull(DB::table('users')->where('username', 'joel')->value('locked_at'));

        // The inventory role cannot correct an issued SOA or allow credit on hold (owner only).
        $this->actingAs($this->user('ana.reyes'));
        $this->post('/billing/statements/1/corrections', ['reason' => 'Typo'])->assertForbidden();
        $this->post('/billing/customers/2/credit-exception')->assertForbidden();
        $this->put('/admin/settings/security', [])->assertForbidden();

        // Nor add a category or a supplier, or touch what a supplier sells (owner only, Dec 2026).
        $this->post('/inventory/categories', ['name' => 'Wipers'])->assertForbidden();
        $this->post('/suppliers', ['name' => 'New Supplier', 'payment_term' => 'net30', 'phone' => '09171234567'])->assertForbidden();
        $this->put('/suppliers/1', ['name' => 'Northstar', 'payment_term' => 'net30', 'phone' => '09171234567'])->assertForbidden();
        $this->patch('/suppliers/1/status')->assertForbidden();
        $this->post('/suppliers/1/products', ['product_id' => 7])->assertForbidden();
        $this->delete('/suppliers/1/products/1')->assertForbidden();
        $this->post('/billing/payments', ['customer_id' => 2, 'amount' => 100, 'method' => 'cash'])->assertForbidden();
        $this->assertDatabaseMissing('suppliers', ['name' => 'New Supplier']);
    }

    public function test_the_no_access_page_explains_and_leads_back(): void
    {
        $this->actingAs($this->user('maricel'))->withoutVite()->get('/admin/users')->assertForbidden()
            ->assertSee("You don't have access to this page", false)
            ->assertSee('Cashier / Sales')
            ->assertSee('Roles &amp; Permissions', false)
            ->assertSee(route('dashboard'));
    }

    public function test_costs_and_profit_are_shown_only_to_the_owner(): void
    {
        $owner = ['/inventory/products' => ['Stock value', 'Cost</th>'], '/inventory/products/1' => ['Supplier costs', 'Price history'],
            '/inventory/categories' => ['Stock value'], '/inventory/stock-counts' => ['Variance value'], '/sales/167' => ['Gross profit']];
        foreach ($owner as $uri => $texts) {
            foreach ($texts as $text) {
                $this->withoutVite()->get($uri)->assertOk()->assertSee($text, false);
                $this->actingAs($this->user('maricel'))->withoutVite()->get($uri)->assertOk()->assertDontSee($text, false);
                $this->actingAs($this->user('owner'));
            }
        }

        // Reports: Inventory / Billing sees sales, never cost or profit, on screen or in the CSV.
        $this->actingAs($this->user('ana.reyes'));
        $this->withoutVite()->get('/reports')->assertOk()->assertSee('Net sales, this month')->assertDontSee('Gross profit');
        $this->withoutVite()->get('/reports/sales')->assertOk()->assertSee('Net sales')
            ->assertDontSee('Gross profit')->assertDontSee('Cost of goods sold')->assertDontSee('Margin');
        $this->withoutVite()->get('/reports/inventory')->assertOk()->assertDontSee('Value at cost')->assertDontSee('Unit cost');
        $csv = $this->get('/reports/sales/export?report=summary&period=custom&from=2026-12-01&to=2026-12-07')->assertOk()->streamedContent();
        $this->assertStringStartsWith("\u{FEFF}Day,Sales,Gross sales,Discounts,Refunds,Net sales\r\n", $csv);
        $this->assertStringEndsWith("Total,32,65235,5,880,64350\r\n", $csv);
    }

    public function test_buttons_show_only_for_actions_the_role_may_do(): void
    {
        // The owner sees every button checked below.
        $this->withoutVite()->get('/purchasing/purchase-orders')->assertOk()->assertSee('New purchase order');
        $this->withoutVite()->get('/purchasing/purchase-orders/62')->assertOk()->assertSee('data-bs-target="#cancel-order"', false);
        $this->withoutVite()->get('/inventory/products/1')->assertOk()->assertSee('Edit product');
        $this->withoutVite()->get('/billing/customers/2')->assertOk()->assertSee('Allow one credit sale');
        $this->withoutVite()->get('/sales/165')->assertOk()->assertSee('Approve cancellation');
        $this->withoutVite()->get('/sales')->assertOk()->assertSee(route('billing.customers.show', 1));

        // Inventory / Billing reads purchase orders but does not create or cancel them (owner-only default).
        $this->actingAs($this->user('ana.reyes'));
        $this->withoutVite()->get('/purchasing/purchase-orders')->assertOk()->assertDontSee('New purchase order')->assertSee('Receive delivery');
        $this->withoutVite()->get('/purchasing/purchase-orders/62')->assertOk()->assertDontSee('data-bs-target="#cancel-order"', false);
        $this->withoutVite()->get('/inventory/products/1')->assertOk()->assertDontSee('Edit product');
        $this->withoutVite()->get('/billing/customers/2')->assertForbidden();
        // Categories and suppliers are added and edited by the owner only (Dec 2026).
        $this->withoutVite()->get('/inventory/categories')->assertOk()->assertDontSee('data-bs-target="#add-category"', false);
        $this->withoutVite()->get('/suppliers')->assertOk()->assertDontSee('Add supplier');
        $this->withoutVite()->get('/suppliers/1')->assertOk()->assertDontSee('Add product')->assertDontSee('Deactivate')
            ->assertDontSee(route('suppliers.edit', 1));
        $this->withoutVite()->get('/reports')->assertOk()->assertDontSee('Customer receivables')->assertDontSee(route('reports.show', 'receivables'));
        $this->withoutVite()->get('/dashboard')->assertOk()
            ->assertSee('Supplier payables')->assertSee('Receive delivery')->assertDontSee('New sale')->assertDontSee('Recent transactions');

        // The cashier: sales work, nothing of purchasing, billing or the owner's approvals.
        $this->actingAs($this->user('maricel'));
        $this->withoutVite()->get('/dashboard')->assertOk()
            ->assertSee('New sale')->assertDontSee('Supplier payables')->assertDontSee('Customer receivables')
            ->assertDontSee('Receive delivery')->assertDontSee('Add product');
        $this->withoutVite()->get('/sales/165')->assertOk()->assertSee('Cancellation requested')->assertDontSee('Approve cancellation');
        // The cashier may open the customer page (to correct a payment), but not record payments.
        $this->withoutVite()->get('/billing/customers')->assertOk()->assertDontSee('Receive payment')->assertDontSee('Add customer');
    }

    public function test_changing_a_level_takes_effect_at_once(): void
    {
        // The owner lets Inventory / Billing create purchase orders (the open client decision).
        $this->setLevel(Role::InventoryBilling, 'purchasing_orders', PermissionLevel::Allowed);
        $this->actingAs($this->user('ana.reyes'));
        $this->withoutVite()->get('/purchasing/purchase-orders')->assertOk()->assertSee('New purchase order');
        $this->withoutVite()->get('/purchasing/purchase-orders/create')->assertOk();

        // Taking discounts away from cashiers: the box disappears and the server refuses one.
        $this->actingAs($this->user('owner'));
        $this->setLevel(Role::Cashier, 'sales_discount', PermissionLevel::None);
        $this->actingAs($this->user('maricel'));
        $this->withoutVite()->get('/sales/create')->assertOk()->assertDontSee('Give a discount');
        $this->post('/sales', ['payment_type' => 'cash', 'tendered' => 100000, 'items' => [['product_id' => 1, 'quantity' => 1]], 'discount' => 10, 'discount_reason' => 'Friend'])
            ->assertSessionHasErrors(['discount' => 'Your role cannot give discounts. Ask the owner.']);

        // Giving cashiers the reports: the menu and the page follow.
        $this->actingAs($this->user('owner'));
        $this->setLevel(Role::Cashier, 'reports_view', PermissionLevel::Allowed);
        $this->assertContains('Reports', $this->menuFor('maricel'));
        $this->withoutVite()->get('/reports/sales')->assertOk()->assertDontSee('Gross profit');
    }

    public function test_owner_only_permissions_stay_with_the_owner(): void
    {
        // Even a stored level cannot give an owner-only permission to another role.
        $this->asFixtures(fn () => DB::table('role_permissions')->where('role', 'inventory_billing')->where('permission', 'reports_profit')->update(['level' => 'allowed']));
        $this->assertSame(PermissionLevel::None, app(RoleService::class)->level(Role::InventoryBilling, 'reports_profit'));
        $this->actingAs($this->user('ana.reyes'))->withoutVite()->get('/reports/sales')->assertOk()->assertDontSee('Gross profit');
    }

    public function test_a_deactivated_or_locked_account_is_signed_out_on_its_next_click(): void
    {
        $this->actingAs($this->user('maricel'))->withoutVite()->get('/sales')->assertOk();
        $this->asFixtures(fn () => DB::table('users')->where('username', 'maricel')->update(['status' => 'inactive']));

        $this->actingAs($this->user('maricel'))->get('/sales')->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => 'Your account was deactivated. Ask the owner if you need access.']);
        $this->assertGuest();

        $this->actingAs($this->user('joel'))->get('/dashboard')->assertRedirect(route('login'))
            ->assertSessionHasErrors(['username' => 'Your account was locked. Ask the owner to unlock it.']);
        $this->assertGuest();
    }
}
