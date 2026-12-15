<?php

namespace Tests\Feature;

use App\Services\Inventory\CategoryService;
use App\Services\Inventory\ProductService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Smoke test: the screens render, and only a real account signs in.
 */
class PageRenderTest extends TestCase
{
    public function test_login_page_renders(): void
    {
        $this->signOut()->withoutVite()->get('/login')
            ->assertOk()
            ->assertSee('Sign in');
    }

    public function test_login_requires_username_and_password(): void
    {
        $this->signOut()->post('/login')->assertSessionHasErrors(['username', 'password']);
    }

    public function test_only_a_real_account_with_its_password_signs_in(): void
    {
        $this->signOut();
        $this->post('/login', ['username' => ' Ana.Reyes ', 'password' => DatabaseSeeder::SAMPLE_PASSWORD])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($this->user('ana.reyes'));
        $this->assertDatabaseHas('sign_in_attempts', ['username' => 'ana.reyes', 'result' => 'success', 'user_id' => 4]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Signed in', 'reference' => 'ana.reyes', 'user_id' => 4]);

        // Signing out ends the session; pages then send you to sign in.
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/admin/users')->assertRedirect(route('login'));

        // A signed-in user who opens the sign-in page goes to the dashboard.
        $this->actingAs($this->user('owner'))->get('/login')->assertRedirect(route('dashboard'));
    }

    public function test_login_explains_why_it_refuses(): void
    {
        $refused = [
            'owner' => 'Wrong username or password. Check both and try again.',
            'nobody' => 'Wrong username or password. Check both and try again.',
            'joel' => 'This account is locked after 5 failed sign-ins in a row. Ask the owner to unlock it.',
            'liza' => 'This account has been deactivated. Ask the owner to reactivate it.',
        ];
        $this->signOut();

        foreach ($refused as $username => $message) {
            // joel and liza are refused even with the right password.
            $password = $username === 'owner' ? 'not-the-password' : DatabaseSeeder::SAMPLE_PASSWORD;
            $this->from('/login')->post('/login', ['username' => $username, 'password' => $password])
                ->assertRedirect('/login')
                ->assertSessionHasErrors(['username' => $message])
                ->assertSessionHasInput('username', $username)
                ->assertSessionMissing('_old_input.password');

            $this->withoutVite()->from('/login')->followingRedirects()->post('/login', ['username' => $username, 'password' => $password])
                ->assertSee($message)->assertSee('value="'.$username.'"', false)->assertSee('role="alert"', false);
            $this->assertGuest();
        }
        $this->assertDatabaseHas('sign_in_attempts', ['username' => 'nobody', 'user_id' => null, 'result' => 'wrong_password']);
        $this->assertDatabaseHas('sign_in_attempts', ['username' => 'liza', 'result' => 'blocked']);
    }

    public function test_five_wrong_passwords_lock_the_account(): void
    {
        $this->signOut();
        foreach (range(1, 4) as $try) {
            $this->post('/login', ['username' => 'paolo', 'password' => "wrong-{$try}"])
                ->assertSessionHasErrors(['username' => 'Wrong username or password. Check both and try again.']);
        }
        $this->post('/login', ['username' => 'paolo', 'password' => 'wrong-5'])
            ->assertSessionHasErrors(['username' => 'This account is locked after 5 failed sign-ins in a row. Ask the owner to unlock it.']);
        $this->post('/login', ['username' => 'paolo', 'password' => DatabaseSeeder::SAMPLE_PASSWORD])->assertSessionHasErrors('username');
        $this->assertGuest();
        $this->assertDatabaseHas('users', ['username' => 'paolo', 'status' => 'locked', 'failed_attempts' => 5]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'Account locked', 'reference' => 'paolo', 'event' => 'security']);

        // A right password before the fifth try starts the count again.
        $this->post('/login', ['username' => 'maricel', 'password' => 'wrong']);
        $this->post('/login', ['username' => 'maricel', 'password' => DatabaseSeeder::SAMPLE_PASSWORD])->assertRedirect(route('dashboard'));
        $this->assertDatabaseHas('users', ['username' => 'maricel', 'failed_attempts' => 0, 'status' => 'active']);
    }

    public function test_a_temporary_password_must_be_changed_first(): void
    {
        $this->signOut()->post('/login', ['username' => 'ramil', 'password' => DatabaseSeeder::SAMPLE_PASSWORD])
            ->assertRedirect(route('account.password.edit'));
        $this->get('/dashboard')->assertRedirect(route('account.password.edit'));
        $this->withoutVite()->get('/account/password')->assertOk()->assertSee('You signed in with a temporary password');

        $this->put('/account/password', ['current_password' => 'wrong', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors(['current_password', 'password']);
        $this->put('/account/password', ['current_password' => DatabaseSeeder::SAMPLE_PASSWORD, 'password' => 'Ramil-Stock-2026', 'password_confirmation' => 'Ramil-Stock-2026'])
            ->assertRedirect(route('dashboard'))->assertSessionHas('success', 'Your password has been changed.');
        $this->get('/dashboard')->assertOk();

        $ramil = $this->user('ramil');
        $this->assertFalse($ramil->must_change_password);
        $this->assertTrue(Hash::check('Ramil-Stock-2026', $ramil->password), 'stored hashed, never as typed');
        $this->assertNotSame('Ramil-Stock-2026', $ramil->getRawOriginal('password'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'Changed own password', 'user_id' => $ramil->id]);
    }

    public function test_root_redirects_to_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }

    public function test_dashboard_renders_every_section(): void
    {
        $this->withoutVite()->get('/dashboard')
            ->assertOk()
            ->assertSeeInOrder([
                'Net sales, today', '₱6,590.00', '6 sales',
                'Net sales, Dec 1 – Dec 7, 2026', 'Receivables aging',
                'Best sellers, today', 'Low-stock items',
                'Recent transactions', 'Supplier payments due', 'Recent deliveries',
            ]);
    }

    public function test_products_list_renders(): void
    {
        $this->withoutVite()->get('/inventory/products')
            ->assertOk()
            ->assertSeeInOrder(['Products', 'Stock value', 'Low stock', 'Out of stock'])
            ->assertSee('Engine Oil 10W-40 (1L)')
            ->assertSee('Wiper Blade 22"')
            ->assertSeeInOrder(['All categories', 'Air Filters', 'Battery Terminals', 'Tire Sealants', 'Wiper Fluid']);
    }

    public function test_products_list_filters(): void
    {
        $this->withoutVite()->get('/inventory/products?q=filter')
            ->assertOk()
            ->assertSee('Oil Filter')
            ->assertSee('Air Filter')
            ->assertDontSee('SPK-PLG-IR');

        $this->withoutVite()->get('/inventory/products?status=out')
            ->assertOk()
            ->assertSee('Wiper Blade')
            ->assertDontSee('OIL-1040-1L');

        $this->withoutVite()->get('/inventory/products?category=Oil+Filters')
            ->assertOk()
            ->assertSee('FLT-OIL-01')
            ->assertDontSee('FLT-AIR-02');

        $this->withoutVite()->get('/inventory/products?q=nothing-matches')
            ->assertOk()
            ->assertSee('No products match your filters');
    }

    public function test_product_details_render(): void
    {
        $this->withoutVite()->get('/inventory/products/4')
            ->assertOk()
            ->assertSeeInOrder(['Brake Pads (Front)', 'BRK-PAD-FR', 'On hand', 'Low stock', 'Recent stock movements', 'DR-0031', 'SR-0154', 'SRN-0004']);
    }

    public function test_selling_price_is_cost_plus_markup(): void
    {
        $this->assertSame(235.00, ProductService::priceFor(180.00, 30)); // 234.00 → 235
        $this->assertSame(1315.00, ProductService::priceFor(1050.00, 25)); // 1,312.50 → 1,315 (halfway goes up)
        $this->assertSame(235.00, ProductService::priceFor(186.00, 25)); // 232.50 → 235 (halves go up)
        $this->assertSame(100.00, ProductService::priceFor(97.00, 5)); // 101.85 → 100
        $this->assertSame(105.00, ProductService::priceFor(100.00, 5));

        // Oil Filter: cost 180 + 30% = 234, rounded to 235
        $this->withoutVite()->get('/inventory/products/3')
            ->assertOk()
            ->assertSeeInOrder(['Edit product', 'Selling price', '₱235.00', 'cost + 30%']);
    }

    public function test_product_details_show_price_history(): void
    {
        // Oil Filter: now 180 + 30% = 235; before, 171 + 30% = 222.30 → 220; first, 171 + 25% = 213.75 → 215
        $this->withoutVite()->get('/inventory/products/3')
            ->assertOk()
            ->assertSeeInOrder([
                'Price history',
                'Current', 'Cost changed', '₱180.00', '30%', '₱235.00',
                'Markup changed', '₱171.00', '30%', '₱220.00',
                'Product added', '₱171.00', '25%', '₱215.00',
                'future sales only',
            ]);
    }

    public function test_product_edit_form_renders(): void
    {
        $response = $this->withoutVite()->get('/inventory/products/3/edit')
            ->assertOk()
            ->assertSeeInOrder(['Edit Oil Filter', 'Product name', 'SKU / part number', 'Category', 'Pricing', 'Cost', 'Markup on cost', 'Selling price', '₱235.00'])
            ->assertSee('value="180"', false)
            ->assertSee('name="_method" value="PUT"', false);

        foreach (config('okaynauto.markup_rates') as $rate) {
            $response->assertSee("<option value=\"{$rate}\"", false);
        }

        $this->assertMatchesRegularExpression('/<option value="30"\s+selected>30%/', $response->getContent());
        $this->withoutVite()->get('/inventory/products/999/edit')->assertNotFound();
    }

    public function test_add_product_form_starts_at_the_default_markup(): void
    {
        $this->withoutVite()->get('/inventory/products')
            ->assertOk()->assertSee(route('inventory.products.create'), false);

        $response = $this->withoutVite()->get('/inventory/products/create')
            ->assertOk()
            ->assertSeeInOrder(['Add product', 'Product name', 'Stock on hand', 'Unit conversions', 'Pricing', 'Markup on cost'])
            ->assertDontSee('name="_method" value="PUT"', false);

        $default = config('okaynauto.default_markup');
        $this->assertMatchesRegularExpression("/<option value=\"{$default}\"\s+selected>{$default}%/", $response->getContent());
    }

    public function test_unit_conversions_show_on_the_product(): void
    {
        $products = app(ProductService::class);
        $this->assertSame('4 boxes', ProductService::inPacks($products->find(1), 48));
        $this->assertSame('7 boxes + 2 pieces', ProductService::inPacks($products->find(7), 30));
        $this->assertNull(ProductService::inPacks($products->find(7), 3)); // less than one box
        $this->assertNull(ProductService::inPacks($products->find(4), 30)); // brake pads have no packs

        // Engine oil: 48 bottles on hand, sold in boxes of 12.
        $this->withoutVite()->get('/inventory/products/1')
            ->assertOk()
            ->assertSeeInOrder(['On hand', '48 bottle', '4 boxes', 'Also comes in', '1 box = 12 bottles']);

        $this->withoutVite()->get('/inventory/products/1/edit')
            ->assertOk()
            ->assertSee('name="conversions[0][unit]" value="box"', false)
            ->assertSee('name="conversions[0][quantity]" value="12"', false);
    }

    public function test_product_update_saves(): void
    {
        $this->put('/inventory/products/3', ['name' => 'Oil Filter', 'sku' => 'FLT-OIL-01', 'category' => 'Oil Filters', 'unit' => 'piece', 'cost' => 200, 'markup' => 15, 'low_stock_level' => 5])
            ->assertRedirect(route('inventory.products.show', 3))
            ->assertSessionHas('success');
        $this->assertDatabaseHas('products', ['id' => 3, 'cost' => 200, 'markup' => 15]);
    }

    public function test_unknown_product_is_404(): void
    {
        $this->withoutVite()->get('/inventory/products/999')->assertNotFound();
    }

    public function test_categories_list_renders_every_category(): void
    {
        // 15 a page: every category is on page 1 or page 2.
        $first = $this->withoutVite()->get('/inventory/categories')
            ->assertOk()
            ->assertSeeInOrder(['Categories', 'In use', 'Empty', 'Need restocking'])
            ->assertSee('Add category')
            ->assertSee('Showing 1–15 of '.count(CategoryService::NAMES).' categories')
            ->getContent();
        $both = $first.$this->get('/inventory/categories?page=2')->assertOk()->getContent();

        foreach (CategoryService::NAMES as $name) {
            $this->assertStringContainsString(e($name), $both);
        }
    }

    public function test_categories_search(): void
    {
        $this->withoutVite()->get('/inventory/categories?q=filter')
            ->assertOk()
            ->assertSee('Cabin Filters')
            ->assertDontSee('Tire Sealants');

        $this->withoutVite()->get('/inventory/categories?q=nothing-matches')
            ->assertOk()
            ->assertSee('No categories match your search');
    }

    public function test_stock_movements_list_and_filters(): void
    {
        $this->withoutVite()->get('/inventory/stock-movements')
            ->assertOk()
            ->assertSeeInOrder(['Stock in', 'Stock out', 'Adjustments', 'SR-0167', 'Showing 1–15 of 80 movements'])
            ->assertDontSee('DR-0029')
            ->assertSee('Record adjustment ADJ-0010');

        // The oldest movements are on the last page.
        $this->withoutVite()->get('/inventory/stock-movements?page=6')
            ->assertOk()
            ->assertSee('DR-0029')
            ->assertSee('Showing 76–80 of 80 movements');

        $this->withoutVite()->get('/inventory/stock-movements?type=adjustment')
            ->assertOk()
            ->assertSee('ADJ-0009')
            ->assertDontSee('DR-0031');

        $this->withoutVite()->get('/inventory/stock-movements?from=2026-12-06&to=2026-12-06')
            ->assertOk()
            ->assertSee('DR-0031')
            ->assertDontSee('SR-0167');

        $this->withoutVite()->get('/inventory/stock-movements?q=nothing-matches')
            ->assertOk()
            ->assertSee('No stock movements match your filters');
    }

    public function test_physical_counts_list_renders(): void
    {
        $this->withoutVite()->get('/inventory/stock-counts')
            ->assertOk()
            ->assertSeeInOrder(['Last completed count', 'Dec 03, 2026', 'PC-0013', 'In progress', 'PC-0012', 'PC-0011']);
    }

    public function test_physical_count_details_show_variances(): void
    {
        $this->withoutVite()->get('/inventory/stock-counts/12')
            ->assertOk()
            ->assertSeeInOrder(['Physical count PC-0012', 'With variance', '3', 'Count sheet', 'Oil Filter', '-1']);

        $this->withoutVite()->get('/inventory/stock-counts/13')
            ->assertOk()
            ->assertSee('Not counted');

        $this->withoutVite()->get('/inventory/stock-counts/999')->assertNotFound();
    }

    public function test_new_count_sheet_renders_and_filters_by_category(): void
    {
        $this->withoutVite()->get('/inventory/stock-counts/create')
            ->assertOk()
            ->assertSee('counted[3]', false)
            ->assertSee('Finish count');

        $this->withoutVite()->get('/inventory/stock-counts/create?category=Batteries')
            ->assertOk()
            ->assertSee('BAT-NS40-MF')
            ->assertDontSee('FLT-OIL-01');
    }

    public function test_inventory_forms_save(): void
    {
        $this->post('/inventory/categories', ['name' => 'Clutch Kits'])
            ->assertRedirect(route('inventory.categories.index'))->assertSessionHas('success', 'Category Clutch Kits added.');
        $this->post('/inventory/stock-movements', ['product_id' => 3, 'type' => 'adjustment', 'quantity' => -1, 'notes' => 'Damaged in storage'])
            ->assertRedirect(route('inventory.movements.index'))->assertSessionHas('success', 'ADJ-0010: -1 Oil Filter (9 → 8).');
        $this->post('/inventory/stock-counts', ['counted' => [3 => 4], 'action' => 'draft'])
            ->assertRedirect(route('inventory.counts.show', 14))->assertSessionHas('success', 'PC-0014 saved as in progress.');
    }

    public function test_customers_list_renders_with_totals(): void
    {
        $this->withoutVite()->get('/billing/customers')
            ->assertOk()
            ->assertSeeInOrder(['Receivables', '₱45,990.00', 'Overdue', '₱22,350.00', 'On credit hold', '1', 'Advances held', '₱2,000.00'])
            ->assertSeeInOrder(['ABC Company', 'Garcia Hardware', 'Lopez Transport', 'No purchases yet', 'Rizal Trucking', 'Credit hold', 'Santos Auto Repair']);
    }

    public function test_customers_list_filters(): void
    {
        $this->withoutVite()->get('/billing/customers?status=hold')
            ->assertOk()
            ->assertSee('Rizal Trucking')
            ->assertDontSee('ABC Company');

        $this->withoutVite()->get('/billing/customers?q=garcia')
            ->assertOk()
            ->assertSee('Garcia Hardware')
            ->assertDontSee('Santos Auto Repair');

        $this->withoutVite()->get('/billing/customers?q=nothing-matches')
            ->assertOk()
            ->assertSee('No customers match your filters');
    }

    public function test_customer_profile_shows_credit_hold_and_aging(): void
    {
        $this->withoutVite()->get('/billing/customers/2')
            ->assertOk()
            ->assertSeeInOrder(['Rizal Trucking', 'Credit hold', 'Allow one credit sale', 'Balance', '₱22,350.00', 'Credit', 'On hold'])
            ->assertDontSee('Available credit')
            ->assertSeeInOrder(['Aging', 'Current', '1–30 days', '₱20,700.00', '31–60 days', '₱0.00', '60+ days', '₱1,650.00'])
            ->assertSeeInOrder(['Unpaid receipts', 'SR-0118', '30 days overdue', 'SR-0098', 'SR-0071', '61 days overdue'])
            ->assertSeeInOrder(['Payments', 'OR-0030', 'Paid receipts', 'SR-0050']);

        $this->withoutVite()->get('/billing/customers/1')
            ->assertOk()
            ->assertDontSee('Allow one credit sale');

        $this->withoutVite()->get('/billing/customers/999')->assertNotFound();
    }

    public function test_customer_forms_render(): void
    {
        $this->withoutVite()->get('/billing/customers/create')
            ->assertOk()
            ->assertSeeInOrder(['Add customer', 'Customer or business name', 'no credit limit', 'Payment terms', 'Billed monthly, due 7 days after month-end', 'Approved by the owner'])
            ->assertDontSee('name="credit_limit"', false);

        $this->withoutVite()->get('/billing/customers/1/edit')
            ->assertOk()
            ->assertSee('value="ABC Company"', false)
            ->assertSee('name="_method" value="PUT"', false);
    }

    public function test_statements_list_final_and_as_of(): void
    {
        // Default: last completed month (November 2026), month-end.
        $this->withoutVite()->get('/billing/statements')
            ->assertOk()
            ->assertSeeInOrder(['Month ending Nov 30, 2026', 'ABC Company', 'November 2026', '₱5,200.00', '₱16,300.00', '₱5,200.00', '₱16,300.00'])
            ->assertSeeInOrder(['Rizal Trucking', 'September – November 2026', 'Includes overdue months'])
            ->assertDontSee('Lopez Transport');

        $this->withoutVite()->get('/billing/statements?type=as_of&date=2026-12-07')
            ->assertOk()
            ->assertSeeInOrder(['As of Dec 07, 2026', 'ABC Company', '₱16,300.00', '₱2,700.00', '₱4,000.00', '₱15,000.00'])
            ->assertSeeInOrder(['Santos Auto Repair', 'Advance ₱2,000.00']);
    }

    public function test_statement_is_printable_with_balances(): void
    {
        $this->withoutVite()->get('/billing/statements/1?type=final&month=2026-11')
            ->assertOk()
            ->assertSeeInOrder([
                'Statement of account', 'Final (month-end)', 'SOA-001-20261130',
                'Bill to', 'ABC Company', 'Terms: Billed monthly, due 7 days after month-end',
                'Previous balance', '₱5,200.00', 'Add: charges', '₱16,300.00', 'Less: payments', '₱5,200.00', 'Outstanding balance', '₱16,300.00',
                'Please pay by', 'Dec 07, 2026',
                'Balance brought forward', 'OR-0040', 'SR-0121', 'SR-0130',
                'Unpaid receipts as of Nov 30, 2026', 'SR-0130', 'SR-0121', 'Aging',
            ])
            ->assertSee('window.print()', false);

        $this->withoutVite()->get('/billing/statements/999')->assertNotFound();
    }

    public function test_payments_list_and_filters(): void
    {
        $this->withoutVite()->get('/billing/payments')
            ->assertOk()
            ->assertSeeInOrder(['Collected', '₱16,600.00', 'OR-0052', 'SR-0110', '₱2,000.00', 'OR-0048', 'OR-0040', 'OR-0030']);

        $this->withoutVite()->get('/billing/payments?method=check')
            ->assertOk()
            ->assertSee('OR-0040')
            ->assertDontSee('OR-0052');

        $this->withoutVite()->get('/billing/payments?from=2026-12-01')
            ->assertOk()
            ->assertSee('OR-0048')
            ->assertDontSee('OR-0030');
    }

    public function test_payment_details_show_allocation(): void
    {
        $this->withoutVite()->get('/billing/payments/52')
            ->assertOk()
            ->assertSeeInOrder(['Payment OR-0052', 'Santos Auto Repair', '₱5,000.00', '₱3,000.00', '₱2,000.00', 'SR-0110']);

        $this->withoutVite()->get('/billing/payments/999')->assertNotFound();
    }

    public function test_receive_payment_lists_open_receipts_oldest_first(): void
    {
        $this->withoutVite()->get('/billing/payments/create')
            ->assertOk()
            ->assertSee('Select a customer to see what they owe');

        $this->withoutVite()->get('/billing/payments/create?customer=2')
            ->assertOk()
            ->assertSeeInOrder(['Rizal Trucking', '₱22,350.00', 'Amount received', 'Applied to, oldest first', 'SR-0071', 'SR-0098', 'SR-0118', 'Advance'])
            ->assertSee('data-balance="1650"', false);
    }

    public function test_billing_forms_save(): void
    {
        $customer = ['name' => 'New Co', 'phone' => '0917 555 0000', 'credit_limit' => 5000, 'owner_approved' => '1'];

        $response = $this->post('/billing/customers', $customer)->assertSessionHas('success', 'New Co added as a trusted customer. They can buy on credit now.');
        $response->assertRedirect(route('billing.customers.show', DB::table('customers')->where('name', 'New Co')->value('id')));
        $this->put('/billing/customers/1', ['name' => 'ABC Company'] + $customer)
            ->assertRedirect(route('billing.customers.show', 1))->assertSessionHas('success', 'ABC Company updated.');
        $this->post('/billing/customers/2/credit-exception')
            ->assertRedirect(route('billing.customers.show', 2))->assertSessionHas('success');
        $this->post('/billing/payments', ['customer_id' => 2, 'date' => '2026-12-07', 'amount' => 1000, 'method' => 'cash'])
            ->assertRedirect(route('billing.payments.show', 53))->assertSessionHas('success', 'OR-0053: payment of ₱1,000.00 from Rizal Trucking recorded. Applied to SR-0071.');
    }
}
