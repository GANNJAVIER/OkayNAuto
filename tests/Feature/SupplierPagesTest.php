<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Suppliers module: screens render from the seeded records,
 * forms validate, and write actions save (backend phases 1 and 2).
 */
class SupplierPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_supplier_list_shows_suppliers_and_balances(): void
    {
        $this->get('/suppliers')
            ->assertOk()
            ->assertSeeInOrder(['Active suppliers', 'Total payable', '₱144,010.00', 'Overdue', '₱32,150.00'])
            ->assertSee('Northstar Lubricants Trading')
            ->assertSee('Rizal Hardware &amp; General Merchandise', false)
            ->assertSee('No agent')
            ->assertSee('Deactivate supplier?')
            ->assertSee('Reactivate supplier?');
    }

    public function test_supplier_list_filters(): void
    {
        $this->get('/suppliers?q=jerome')
            ->assertOk()
            ->assertSee('Bayview Auto Parts Distributor')
            ->assertDontSee('Northstar Lubricants Trading');

        $this->get('/suppliers?term=net90')
            ->assertSee('Kalayaan Tire')
            ->assertDontSee('Bayview Auto Parts');

        $this->get('/suppliers?q=nobody')
            ->assertSee('No suppliers match your filters');
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    public static function listStates(): array
    {
        return [
            'suppliers' => ['/suppliers', 'No suppliers yet', "couldn't load the suppliers"],
            'payables' => ['/suppliers/payables', 'No supplier invoices', "couldn't load the supplier invoices"],
            'comparison' => ['/suppliers/price-comparison', 'Nothing to compare yet', "couldn't load the supplier prices"],
        ];
    }

    #[DataProvider('listStates')]
    public function test_list_pages_have_empty_and_error_states(string $uri, string $empty, string $error): void
    {
        $this->get("$uri?preview=empty")->assertOk()->assertSee($empty);
        $this->get("$uri?preview=error")->assertOk()->assertSee($error, false)->assertSee('Try again');
    }

    public function test_supplier_details_page(): void
    {
        $this->get('/suppliers/2')
            ->assertOk()
            ->assertSeeInOrder(['Bayview Auto Parts Distributor', 'overdue', 'Details', '30 days', 'Agents', 'Jerome Santos'])
            ->assertSeeInOrder(['Products', 'Invoices', 'Payments', 'Purchase history'])
            ->assertSee('Only supplier')
            ->assertSee('INV-B-8701')
            ->assertSee('Voided')
            ->assertSee('Awaiting delivery')
            ->assertSee('Add product to Bayview');
    }

    public function test_inactive_supplier_without_agents(): void
    {
        $this->get('/suppliers/5')
            ->assertOk()
            ->assertSee('This supplier is')
            ->assertSee('No agents recorded')
            ->assertSee('No invoices')
            ->assertSee('Reactivate');
    }

    public function test_unknown_supplier_is_not_found(): void
    {
        $this->get('/suppliers/99')->assertNotFound();
        $this->get('/suppliers/payables/99')->assertNotFound();
    }

    public function test_create_and_edit_forms(): void
    {
        $this->get('/suppliers/create')->assertOk()->assertSee('Add supplier')->assertSee('Add agent')->assertSee('About payment terms')
            ->assertSee('Delivered Dec 7 → due Jan 6'); // 30 days from SampleData::TODAY
        $this->get('/suppliers/1/edit')->assertOk()->assertSee('value="Northstar Lubricants Trading"', false)->assertSee('Ramon Dizon');
        $this->get('/suppliers/5/edit')->assertOk()->assertDontSee('name="agents[0][name]"', false);
    }

    public function test_supplier_form_validation(): void
    {
        $this->post('/suppliers', ['email' => 'not-an-email', 'agents' => [['phone' => '0917']]])
            ->assertSessionHasErrors(['name', 'payment_term', 'phone', 'email', 'agents.0.name']);
    }

    public function test_tin_format_message(): void
    {
        $this->post('/suppliers', ['name' => 'X', 'payment_term' => 'net30', 'phone' => '0917', 'tin' => '12345'])
            ->assertSessionHasErrors(['tin' => 'Enter the TIN as 000-000-000-000 (the last part has 3 to 5 digits).']);
    }

    public function test_blank_agent_rows_are_ignored(): void
    {
        // A row with only the pre-filled role is dropped, not saved as a nameless agent.
        $this->post('/suppliers', [
            'name' => 'New Supplier', 'payment_term' => 'net30', 'phone' => '0917-555-0100',
            'agents' => [['name' => '', 'role' => 'Sales agent', 'phone' => '', 'messenger' => '']],
        ])->assertSessionHasNoErrors()->assertRedirect(route('suppliers.show', DB::table('suppliers')->where('code', 'SUP-K')->value('id')));
        $this->assertDatabaseCount('supplier_agents', 12);

        // A row with a phone but no name still needs the name, under its own index.
        $this->post('/suppliers', [
            'name' => 'New Supplier', 'payment_term' => 'net30', 'phone' => '0917-555-0100',
            'agents' => [['role' => 'Sales agent'], 3 => ['phone' => '0917']],
        ])->assertSessionHasErrors(['agents.3.name'])->assertSessionDoesntHaveErrors(['agents.0.name']);
    }

    public function test_add_product_lists_only_products_not_yet_sold(): void
    {
        // Northstar (1) sells engine oil (a quote), ATF and coolant only.
        $html = $this->get('/suppliers/1')->assertOk()->getContent();
        preg_match('/<select id="add-product-id".*?<\/select>/s', $html, $select);

        $this->assertStringNotContainsString('OIL-1040-1L', $select[0]);
        $this->assertStringContainsString('SPK-PLG-IR', $select[0]);
    }

    public function test_supplier_saves(): void
    {
        $this->post('/suppliers', ['name' => 'New Supplier', 'payment_term' => 'net30', 'phone' => '0917-555-0100'])
            ->assertRedirect(route('suppliers.show', DB::table('suppliers')->where('code', 'SUP-K')->value('id')))
            ->assertSessionHas('success')
            ->assertSessionMissing('info');

        $this->put('/suppliers/1', ['name' => 'Northstar', 'payment_term' => 'net120', 'phone' => '0917'])
            ->assertRedirect(route('suppliers.show', 1));

        $this->patch('/suppliers/1/status')->assertRedirect(route('suppliers.show', 1))->assertSessionHas('success');
    }

    public function test_supplier_products(): void
    {
        $this->post('/suppliers/1/products', ['product_id' => 1, 'cost' => 240])
            ->assertSessionHasErrors(['product_id']);

        $this->post('/suppliers/1/products', ['product_id' => 3, 'cost' => 800])
            ->assertRedirect(route('suppliers.show', 1))->assertSessionHas('success');

        $this->put('/suppliers/1/products/1', ['new_cost' => ''])->assertSessionHasErrors(['new_cost']);
        $this->put('/suppliers/1/products/1', ['new_cost' => 245])
            ->assertRedirect(route('suppliers.show', 1))
            ->assertSessionHas('success', 'Purchase cost of Engine Oil 10W-40 (1L) updated.');
        $this->delete('/suppliers/1/products/1')->assertRedirect(route('suppliers.show', 1));

        // Product 7 is not sold by supplier 1; supplier 99 does not exist.
        $this->put('/suppliers/1/products/7', ['new_cost' => 1])->assertNotFound();
        $this->delete('/suppliers/1/products/7')->assertNotFound();
        $this->post('/suppliers/99/products', ['product_id' => 3, 'cost' => 1])->assertNotFound();
    }

    public function test_payables_list_and_filters(): void
    {
        $this->get('/suppliers/payables')
            ->assertOk()
            ->assertSeeInOrder(['Outstanding', 'Overdue', 'Due in 7 days', 'Paid this month'])
            ->assertSee('19 days overdue')
            ->assertSee('Due in 7 days')
            ->assertSee('Record supplier payment');

        $this->get('/suppliers/payables?status=overdue')
            ->assertSee('INV-D-0552')
            ->assertSee('INV-B-8701')
            ->assertDontSee('INV-C-3391');

        $this->get('/suppliers/payables?status=paid')->assertSee('INV-A-1207')->assertDontSee('INV-B-8812');
        $this->get('/suppliers/payables?q=zzz')->assertSee('No invoices match your filters');
    }

    public function test_payable_details(): void
    {
        $this->get('/suppliers/payables/2')
            ->assertOk()
            ->assertSee('19 days overdue.')
            ->assertSee('PAY-0031')
            ->assertSee('Void payment PAY-0031?');

        $this->get('/suppliers/payables/6')->assertOk()->assertSee('Fully paid');
        $this->get('/suppliers/payables/3')->assertOk()->assertSee('No payments yet');
    }

    public function test_payment_validation_and_save(): void
    {
        $this->post('/suppliers/payables/1/payments', ['amount' => 99999, 'paid_on' => '2099-01-01', 'method' => 'check'])
            ->assertSessionHasErrors(['amount', 'paid_on', 'reference']);

        $this->post('/suppliers/payables/1/payments', ['amount' => 4000, 'paid_on' => '2026-12-07', 'method' => 'check', 'reference' => 'MBTC 0045900'])
            ->assertRedirect(route('suppliers.payables.show', 1))
            ->assertSessionHas('success', 'PAY-0042: payment of ₱4,000.00 recorded for INV-B-8701.');

        $this->post('/suppliers/payables/6/payments', ['amount' => 1, 'paid_on' => '2026-12-07', 'method' => 'check', 'reference' => 'MBTC 0045901'])
            ->assertSessionHas('error');
    }

    public function test_voiding_a_payment_needs_a_reason(): void
    {
        $this->post('/suppliers/payables/2/payments/PAY-0031/void')->assertSessionHasErrors(['reason']);
        $this->post('/suppliers/payables/2/payments/PAY-0031/void', ['reason' => 'Duplicate entry'])
            ->assertRedirect(route('suppliers.payables.show', 2));

        $this->post('/suppliers/payables/2/payments/PAY-9999/void', ['reason' => 'x'])->assertNotFound();
        $this->post('/suppliers/payables/5/payments/PAY-0039/void', ['reason' => 'x'])->assertSessionHas('error');
    }

    public function test_price_comparison(): void
    {
        $this->get('/suppliers/price-comparison')
            ->assertOk()
            ->assertSeeInOrder(['Engine Oil 10W-40 (1L)', 'Southpoint', '₱228.00', 'Lowest', 'Dec 01, 2026', 'Northstar', '₱232.00', '+₱4.00', 'Quote', 'Laguna Lakeside', '₱236.00', '+₱8.00', 'Quote', 'Bayview', '₱240.00', '+₱12.00'])
            ->assertSee('1 supplier only');

        $this->get('/suppliers/price-comparison?category=Batteries')
            ->assertSee('Battery NS40 Maintenance-Free')
            ->assertDontSee('Engine Oil 10W-40');
    }

    public function test_sidebar_links_to_price_comparison(): void
    {
        $this->get('/suppliers/price-comparison')->assertSee(route('suppliers.comparison.index'));
    }
}
