<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Billing and Inventory forms validate before answering pending(), like every
 * other module, so their error states can be designed and tested now.
 */
class FormValidationTest extends TestCase
{
    public function test_customer_form_rules(): void
    {
        // Trusted customers have no credit limit (BR-08): the form never asks for one.
        $this->post('/billing/customers', [])
            ->assertSessionHasErrors(['name', 'phone', 'owner_approved'])
            ->assertSessionDoesntHaveErrors('credit_limit');

        $this->post('/billing/customers', ['name' => 'abc company', 'phone' => '09171234567', 'owner_approved' => '1'])
            ->assertSessionHasErrors(['name' => 'A customer with this name already exists.']);

        // Keeping its own name while editing is fine.
        $this->put('/billing/customers/1', ['name' => 'ABC Company', 'phone' => '09171234567', 'owner_approved' => '1'])
            ->assertSessionHasNoErrors();

        $this->put('/billing/customers/99', [])->assertNotFound();
    }

    public function test_credit_exception_only_for_customers_on_hold(): void
    {
        $this->from('/billing/customers/1')->post('/billing/customers/1/credit-exception')
            ->assertRedirect('/billing/customers/1')->assertSessionHas('error');
    }

    public function test_payment_form_rules(): void
    {
        $this->post('/billing/payments', [])->assertSessionHasErrors(['customer_id', 'date', 'amount', 'method']);

        // A future date is refused.
        $this->post('/billing/payments', ['customer_id' => 99, 'date' => today()->addDay()->toDateString(), 'amount' => 0, 'method' => 'check'])
            ->assertSessionHasErrors(['customer_id', 'date', 'amount', 'reference_no']);
    }

    public function test_category_form_rules(): void
    {
        $this->post('/inventory/categories', ['_modal' => 'add-category'])->assertSessionHasErrors('name');
        $this->post('/inventory/categories', ['name' => 'air filters'])
            ->assertSessionHasErrors(['name' => 'This category already exists.']);

        // The modal reopens after a failed submit.
        $this->followingRedirects()->from('/inventory/categories')
            ->post('/inventory/categories', ['_modal' => 'add-category'])
            ->assertSee('data-reopen-modal="add-category"', false);
    }

    public function test_product_form_rules(): void
    {
        $this->put('/inventory/products/3', [])
            ->assertSessionHasErrors(['name', 'sku', 'category', 'unit', 'cost', 'markup']);

        $this->put('/inventory/products/3', ['name' => 'Oil Filter', 'sku' => 'flt-air-02', 'category' => 'Nope', 'unit' => 'piece', 'cost' => 180, 'markup' => 7, 'low_stock_level' => 5])
            ->assertSessionHasErrors(['sku' => 'Another product already uses this SKU.', 'category', 'markup']);

        $this->put('/inventory/products/3', ['name' => 'Oil Filter', 'sku' => 'FLT-OIL-01', 'category' => 'Oil Filters', 'unit' => 'piece', 'cost' => 180, 'markup' => 30, 'low_stock_level' => 5])
            ->assertRedirect(route('inventory.products.show', 3))->assertSessionHas('success', 'Oil Filter updated.');
    }

    public function test_add_product_rules(): void
    {
        $valid = ['name' => 'Brake Fluid DOT4', 'sku' => 'BRK-FLD-D4', 'category' => 'Brake Pads', 'unit' => 'bottle', 'cost' => 150, 'markup' => 25, 'stock' => 12, 'low_stock_level' => 5];

        $this->post('/inventory/products', [])
            ->assertSessionHasErrors(['name', 'sku', 'category', 'unit', 'cost', 'markup', 'stock']);

        $this->post('/inventory/products', ['sku' => 'oil-1040-1l', 'stock' => -1] + $valid)
            ->assertSessionHasErrors(['sku' => 'Another product already uses this SKU.', 'stock']);

        $this->post('/inventory/products', $valid)
            ->assertSessionHas('success', 'Brake Fluid DOT4 added.')
            ->assertRedirect(route('inventory.products.show', DB::table('products')->where('sku', 'BRK-FLD-D4')->value('id')));
    }

    public function test_unit_conversion_rules(): void
    {
        $valid = ['name' => 'Engine Oil 10W-40 (1L)', 'sku' => 'OIL-1040-1L', 'category' => 'Engine Oil', 'unit' => 'bottle', 'cost' => 240, 'markup' => 25, 'low_stock_level' => 5];

        // Blank rows are ignored.
        $this->put('/inventory/products/1', $valid + ['conversions' => [['unit' => '', 'quantity' => ''], ['unit' => 'box', 'quantity' => 12]]])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(['box' => 12], DB::table('product_conversions')->where('product_id', 1)->pluck('quantity', 'unit')->all());

        $this->put('/inventory/products/1', $valid + ['conversions' => [
            ['unit' => 'Bottle', 'quantity' => 1],
            ['unit' => 'box', 'quantity' => ''],
            ['unit' => 'BOX', 'quantity' => 24],
        ]])->assertSessionHasErrors([
            'conversions.0.unit' => 'A pack needs a different unit from the product.',
            'conversions.0.quantity' => 'A pack holds at least 2.',
            'conversions.1.quantity' => 'Enter how many are in one pack.',
            'conversions.2.unit' => 'This pack unit is already listed.',
        ]);

        $this->put('/inventory/products/1', $valid + ['conversions' => array_fill(0, 4, ['unit' => 'box', 'quantity' => 12])])
            ->assertSessionHasErrors(['conversions' => 'Add at most 3 unit conversions.']);
    }

    public function test_stock_adjustment_rules(): void
    {
        // Inventory records only adjustments; deliveries, sales and returns record their own movements.
        $this->post('/inventory/stock-movements', [])->assertSessionHasErrors(['product_id', 'quantity', 'notes']);
        $this->post('/inventory/stock-movements', ['product_id' => 1, 'quantity' => 0, 'notes' => 'x'])
            ->assertSessionHasErrors(['quantity' => 'The quantity cannot be zero.']);

        // Wipers are out of stock; there are 6 batteries.
        $this->post('/inventory/stock-movements', ['product_id' => 8, 'quantity' => -1, 'notes' => 'Lost'])
            ->assertSessionHasErrors(['quantity' => 'Only 0 piece of Wiper Blade 22" in stock.']);
        $this->post('/inventory/stock-movements', ['product_id' => 5, 'quantity' => -7, 'notes' => 'Cracked'])
            ->assertSessionHasErrors('quantity');

        $this->post('/inventory/stock-movements', ['product_id' => 3, 'quantity' => 2, 'notes' => 'Found in the back room'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'ADJ-0010: +2 Oil Filter (9 → 11).');
    }

    public function test_stock_count_rules(): void
    {
        $this->post('/inventory/stock-counts', ['action' => 'draft'])->assertSessionHasErrors('counted');
        $this->post('/inventory/stock-counts', ['counted' => [3 => -1], 'action' => 'draft'])->assertSessionHasErrors('counted.3');

        // Finishing needs every product on the sheet; Batteries has one.
        $this->post('/inventory/stock-counts', ['counted' => [3 => 4], 'action' => 'complete'])->assertSessionHasErrors('counted');
        $this->post('/inventory/stock-counts', ['category' => 'Batteries', 'counted' => [5 => 3], 'action' => 'complete'])
            ->assertRedirect(route('inventory.counts.show', 14))->assertSessionHas('success', 'PC-0014 finished: stock now matches the count.');
    }
}
