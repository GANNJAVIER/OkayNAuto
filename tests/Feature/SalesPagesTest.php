<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Sales screens render with the seeded sales; forms validate, then save
 * (SalesSavingTest checks what is saved).
 */
class SalesPagesTest extends TestCase
{
    public function test_sales_history_renders_with_totals(): void
    {
        $this->withoutVite()->get('/sales')
            ->assertOk()
            ->assertSeeInOrder(['Receipts today', '₱6,590.00', '6 sales · before refunds', 'Pending items', 'Cancellations to approve'])
            ->assertSeeInOrder(['SR-0167', 'Walk-in', 'Pending items', 'SR-0166', 'ABC Company', 'SR-0165', 'Cancellation requested']);
    }

    public function test_sales_history_filters_and_states(): void
    {
        $this->withoutVite()->get('/sales?type=credit')
            ->assertOk()->assertSee('SR-0166')->assertDontSee('SR-0167');

        $this->withoutVite()->get('/sales?status=partially_released')
            ->assertOk()->assertSee('SR-0154')->assertSee('SR-0167')->assertDontSee('SR-0166');

        $this->withoutVite()->get('/sales?q=brake')
            ->assertOk()->assertSee('SR-0121')->assertDontSee('SR-0162');

        $this->withoutVite()->get('/sales?from=2026-12-07&to=2026-12-07')
            ->assertOk()->assertSee('SR-0162')->assertDontSee('SR-0161');

        $this->withoutVite()->get('/sales?q=nothing-matches')
            ->assertOk()->assertSee('No sales match your filters');

        $this->withoutVite()->get('/sales?preview=empty')->assertOk()->assertSee('No sales yet');
        $this->withoutVite()->get('/sales?preview=error')->assertOk()->assertSee("We couldn't load the sales", false);
    }

    public function test_new_sale_screen_renders(): void
    {
        $this->withoutVite()->get('/sales/create')
            ->assertOk()
            ->assertSeeInOrder(['New sale', 'SR-0168', 'Products', 'Engine Oil 10W-40 (1L)', 'Cart', 'Customer and payment', 'Cash', 'Credit'])
            ->assertSee('Rizal Trucking (credit hold)')
            ->assertSee('Give a discount')->assertDontSee('Give a discount (owner approval)')
            ->assertSee('data-pos-products', false);

        // A cashier gives discounts with the owner's approval (the default level).
        $this->actingAs($this->user('maricel'))->withoutVite()->get('/sales/create')
            ->assertOk()->assertSee('Give a discount (owner approval)');
    }

    public function test_receipt_renders_with_pending_items(): void
    {
        $this->withoutVite()->get('/sales/167')
            ->assertOk()
            ->assertSeeInOrder(['Receipt SR-0167', 'Sales receipt', 'Wiper Blade 22"', '0 released, 2 pending', 'Total', '₱1,315.00', 'Change', '₱185.00'])
            ->assertSeeInOrder(['Release pending items', 'waiting for stock'])
            ->assertSee('Request cancellation')
            ->assertDontSee('window.print()', false);

        $this->withoutVite()->get('/sales/999')->assertNotFound();
    }

    public function test_credit_receipt_shows_its_statement(): void
    {
        $this->withoutVite()->get('/sales/166')
            ->assertOk()
            ->assertSeeInOrder(['Charge sales invoice', 'ABC Company', '₱2,700.00', 'Charged to account', 'December 2026 statement of account, due Jan 07, 2027']);
    }

    public function test_cancellation_states_on_the_receipt(): void
    {
        $this->withoutVite()->get('/sales/165')
            ->assertOk()
            ->assertSeeInOrder(['Cancellation requested', 'Maricel Dela Cruz', 'Reject', 'Approve cancellation'])
            ->assertDontSee('Request cancellation');

        $this->withoutVite()->get('/sales/152')
            ->assertOk()
            ->assertSeeInOrder(['Cancelled', 'Customer left without paying.'])
            ->assertDontSee('Return / exchange');
    }

    public function test_returns_list_and_slip(): void
    {
        $this->withoutVite()->get('/sales/returns')
            ->assertOk()
            ->assertSeeInOrder(['Returns this month', '3', 'Refunded this month', '₱880.00'])
            ->assertSeeInOrder(['RT-0013', 'SR-0159', 'RT-0012', 'SR-0146', 'RT-0011', 'SR-0140']);

        $this->withoutVite()->get('/sales/returns?resolution=exchange')
            ->assertOk()->assertSee('RT-0013')->assertDontSee('RT-0012');

        $this->withoutVite()->get('/sales/returns/12')
            ->assertOk()
            ->assertSeeInOrder(['Return slip', 'RT-0012', 'SR-0146', 'Air Filter', '₱360.00', 'Back to stock', '1']);

        $this->withoutVite()->get('/sales/returns/999')->assertNotFound();
    }

    public function test_new_return_finds_the_receipt(): void
    {
        $this->withoutVite()->get('/sales/returns/create')
            ->assertOk()->assertSee('Find receipt')->assertDontSee('Items to return');

        $this->withoutVite()->get('/sales/returns/create?receipt=SR-0159')
            ->assertOk()
            ->assertSeeInOrder(['SR-0159', 'Items to return', 'Engine Oil 10W-40 (1L)', '1 already returned', 'Record return'])
            ->assertDontSee('past the');

        $this->withoutVite()->get('/sales/returns/create?receipt=SR-0130')
            ->assertOk()->assertSee('past the 7-day return period');

        $this->withoutVite()->get('/sales/returns/create?receipt=SR-9999')
            ->assertOk()->assertSee('No receipt SR-9999');
    }

    public function test_sale_form_validates_then_saves(): void
    {
        $this->post('/sales', ['payment_type' => 'cash'])->assertSessionHasErrors(['items', 'tendered']);

        // Credit for a customer on hold is refused.
        $this->post('/sales', ['payment_type' => 'credit', 'customer_id' => 2, 'items' => [['product_id' => 1, 'quantity' => 1]]])
            ->assertSessionHasErrors('customer_id');

        // Not enough cash.
        $this->post('/sales', ['payment_type' => 'cash', 'tendered' => 100, 'items' => [['product_id' => 1, 'quantity' => 1]]])
            ->assertSessionHasErrors('tendered');

        // A discount needs a reason.
        $this->post('/sales', ['payment_type' => 'cash', 'tendered' => 300, 'discount' => 20, 'items' => [['product_id' => 1, 'quantity' => 1]]])
            ->assertSessionHasErrors('discount_reason');

        $this->post('/sales', ['payment_type' => 'cash', 'tendered' => 1000, 'items' => [['product_id' => 8, 'quantity' => 2]]])
            ->assertRedirect(route('sales.show', 168))
            ->assertSessionHas('success', 'Sale SR-0168 of ₱730.00 recorded. Change: ₱270.00. 2 items are pending until stock arrives.');

        $this->post('/sales', ['payment_type' => 'credit', 'customer_id' => 1, 'items' => [['product_id' => 4, 'quantity' => 2]]])
            ->assertRedirect(route('sales.show', 169))->assertSessionHas('success', 'Sale SR-0169 of ₱2,630.00 recorded.');
    }

    public function test_release_and_cancellation_actions(): void
    {
        $this->post('/sales/154/release', ['release' => [4 => 3]])->assertSessionHasErrors('release.4');
        $this->post('/sales/154/release', ['release' => [4 => 2]])
            ->assertRedirect(route('sales.show', 154))->assertSessionHas('success', '2 pending items released for SR-0154.');
        $this->post('/sales/154/release', ['release' => [4 => 1]])->assertSessionHas('error', 'SR-0154 has no pending items.');
        $this->post('/sales/166/release')->assertSessionHas('error');

        $this->post('/sales/166/cancellation')->assertSessionHasErrors('reason');
        $this->post('/sales/166/cancellation', ['reason' => 'Wrong customer'])
            ->assertRedirect(route('sales.show', 166))->assertSessionHas('success', "Cancellation of SR-0166 requested. It waits for the owner's approval.");
        $this->post('/sales/152/cancellation', ['reason' => 'Again'])->assertSessionHas('error');
        // Rejected once already (SR-0146): a return is the way now.
        $this->post('/sales/146/cancellation', ['reason' => 'Again'])->assertSessionHasErrors('reason');

        $this->post('/sales/165/cancellation/approve')->assertRedirect(route('sales.show', 165))
            ->assertSessionHas('success', 'SR-0165 cancelled. Released items go back to stock. Refund the cash to the customer.');
        $this->post('/sales/165/cancellation/approve')->assertSessionHas('error');
        $this->post('/sales/166/cancellation/reject')->assertSessionHasErrors('reason');
        $this->post('/sales/166/cancellation/reject', ['reason' => 'The sale was right.'])
            ->assertRedirect(route('sales.show', 166))->assertSessionHas('success', 'Cancellation of SR-0166 rejected. The sale stands.');
        $this->post('/sales/167/cancellation/approve')->assertSessionHas('error');
    }

    public function test_return_form_validates_then_saves(): void
    {
        $this->post('/sales/returns', ['sale_id' => 159])->assertSessionHasErrors('reason');
        $this->post('/sales/returns', ['sale_id' => 159, 'reason' => 'Leak', 'items' => [1 => ['quantity' => 0]]])
            ->assertSessionHasErrors('items');
        $this->post('/sales/returns', ['sale_id' => 159, 'reason' => 'Leak', 'items' => [1 => ['quantity' => 4, 'condition' => 'damaged', 'resolution' => 'refund']]])
            ->assertSessionHasErrors('items.1.quantity');

        // Past the return period without the owner's approval.
        $this->post('/sales/returns', ['sale_id' => 130, 'reason' => 'Late', 'items' => [2 => ['quantity' => 1, 'condition' => 'sellable', 'resolution' => 'refund']]])
            ->assertSessionHasErrors('owner_approved');

        $this->post('/sales/returns', ['sale_id' => 159, 'reason' => 'Leak', 'items' => [1 => ['quantity' => 1, 'condition' => 'damaged', 'resolution' => 'refund']]])
            ->assertRedirect(route('sales.returns.show', 14))
            ->assertSessionHas('success', 'Return RT-0014 recorded for SR-0159. Refund ₱300.00 in cash.');
    }
}
