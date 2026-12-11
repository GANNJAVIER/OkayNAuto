<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Billing and Inventory forms validate before answering pending(), like every
 * other module, so their error states can be designed and tested now.
 */
class FormValidationTest extends TestCase
{
    public function test_customer_form_rules(): void
    {
        $this->post('/billing/customers', [])
            ->assertSessionHasErrors(['name', 'phone', 'credit_limit', 'owner_approved']);

        $this->post('/billing/customers', ['name' => 'abc company', 'phone' => '0917', 'credit_limit' => 1000, 'owner_approved' => '1'])
            ->assertSessionHasErrors(['name' => 'A customer with this name already exists.']);

        // Keeping its own name while editing is fine.
        $this->put('/billing/customers/1', ['name' => 'ABC Company', 'phone' => '0917', 'credit_limit' => -1, 'owner_approved' => '1'])
            ->assertSessionHasErrors('credit_limit')->assertSessionDoesntHaveErrors('name');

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

        $this->post('/billing/payments', ['customer_id' => 99, 'date' => '2026-12-08', 'amount' => 0, 'method' => 'check'])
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

        $this->put('/inventory/products/3', ['name' => 'Oil Filter', 'sku' => 'flt-air-02', 'category' => 'Nope', 'unit' => 'piece', 'cost' => 180, 'markup' => 7])
            ->assertSessionHasErrors(['sku' => 'Another product already uses this SKU.', 'category', 'markup']);

        $this->put('/inventory/products/3', ['name' => 'Oil Filter', 'sku' => 'FLT-OIL-01', 'category' => 'Oil Filters', 'unit' => 'piece', 'cost' => 180, 'markup' => 30])
            ->assertRedirect(route('inventory.products.show', 3))->assertSessionHas('info');
    }

    public function test_stock_movement_rules(): void
    {
        $this->post('/inventory/stock-movements', [])->assertSessionHasErrors(['product_id', 'type', 'quantity', 'notes']);

        $this->post('/inventory/stock-movements', ['product_id' => 1, 'type' => 'stock_in', 'quantity' => -2, 'notes' => 'x'])
            ->assertSessionHasErrors(['quantity' => 'Use a positive quantity. Only an adjustment can be negative.']);

        // Wipers are out of stock.
        $this->post('/inventory/stock-movements', ['product_id' => 8, 'type' => 'stock_out', 'quantity' => 1, 'notes' => 'Lost'])
            ->assertSessionHasErrors('quantity');
        $this->post('/inventory/stock-movements', ['product_id' => 5, 'type' => 'adjustment', 'quantity' => -4, 'notes' => 'Cracked'])
            ->assertSessionHasErrors('quantity');
    }

    public function test_stock_count_rules(): void
    {
        $this->post('/inventory/stock-counts', ['action' => 'draft'])->assertSessionHasErrors('counted');
        $this->post('/inventory/stock-counts', ['counted' => [3 => -1], 'action' => 'draft'])->assertSessionHasErrors('counted.3');

        // Finishing needs every product on the sheet; Batteries has one.
        $this->post('/inventory/stock-counts', ['counted' => [3 => 4], 'action' => 'complete'])->assertSessionHasErrors('counted');
        $this->post('/inventory/stock-counts', ['category' => 'Batteries', 'counted' => [5 => 3], 'action' => 'complete'])
            ->assertRedirect(route('inventory.counts.index'))->assertSessionHas('success', 'Count finished.');
    }
}
