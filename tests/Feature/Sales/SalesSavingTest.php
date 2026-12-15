<?php

namespace Tests\Feature\Sales;

use App\Enums\AuditEvent;
use App\Enums\SaleStatus;
use App\Services\Billing\CustomerService;
use App\Services\Sales\SaleService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Backend phase 3: sales, pending items, cancellations, returns and trusted
 * customers are saved in PostgreSQL. Each form: it saves, it refuses bad
 * input, the wrong role is refused, and the audit entry is written.
 *
 * Sample accounts: maricel (cashier) sells, returns and asks to cancel, and
 * gives discounts only with the owner's approval; the owner approves
 * cancellations and credit-hold exceptions; ana.reyes (inventory/billing)
 * adds customers but does not sell. Seeded stock: engine oil (1) 48, brake
 * pads (4) 3, air filter (6) 15, spark plugs (7) 30, wiper blades (8) 0.
 */
class SalesSavingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function audit(string $action, string $reference): object
    {
        $row = DB::table('audit_logs')->where('action', $action)->where('reference', $reference)->orderByDesc('id')->first();
        $this->assertNotNull($row, "No audit entry \"$action\" for $reference.");

        return $row;
    }

    private function stock(int $productId): int
    {
        return (int) DB::table('products')->where('id', $productId)->value('stock');
    }

    private function balance(int $customerId): float
    {
        return (float) app(CustomerService::class)->find($customerId)->balance;
    }

    private function sell(array $data): TestResponse
    {
        return $this->post('/sales', $data + ['payment_type' => 'cash']);
    }

    public function test_cash_sale_lowers_stock_keeps_price_and_cost_and_is_audited(): void
    {
        $this->actingAs($this->user('maricel'));

        $this->sell(['tendered' => 1200, 'items' => [['product_id' => 1, 'quantity' => 3], ['product_id' => 10, 'quantity' => 1]]])
            ->assertSessionHasNoErrors()->assertRedirect(route('sales.show', 168))
            ->assertSessionHas('success', 'Sale SR-0168 of ₱1,110.00 recorded. Change: ₱90.00.');

        $this->assertDatabaseHas('sales', ['id' => 168, 'payment_type' => 'cash', 'customer_id' => null, 'cashier_id' => 2, 'tendered' => 1200, 'discount' => 0]);
        $this->assertDatabaseHas('sale_items', ['sale_id' => 168, 'product_id' => 1, 'quantity' => 3, 'unit_price' => 300, 'unit_cost' => 240, 'released' => 3]);
        $this->assertSame(45, $this->stock(1));
        $this->assertSame(25, $this->stock(10));
        $this->assertDatabaseHas('stock_movements', ['product_id' => 1, 'type' => 'stock_out', 'source' => 'Sale', 'reference' => 'SR-0168', 'quantity' => -3, 'unit_cost' => 240, 'user_id' => 2]);

        $audit = $this->audit('Cash sale', 'SR-0168');
        $this->assertSame(AuditEvent::Created->value, $audit->event);
        $this->assertSame(2, (int) $audit->user_id);
        $this->assertSame('₱1,110.00.', $audit->description);

        // A later cost change does not move the stored price and cost.
        $this->asFixtures(fn () => DB::table('products')->where('id', 1)->update(['cost' => 500]));
        $sale = app(SaleService::class)->find(168);
        $this->assertSame(240.0, $sale->items->firstWhere('product_id', 1)->unit_cost);
        $this->assertSame(1110.0, $sale->total);

        // The cashier's receipt shows no cost or profit (₱1,110.00 − ₱880.00 = ₱230.00).
        $this->get('/sales/168')->assertOk()->assertSeeInOrder(['Receipt SR-0168', 'Maricel Dela Cruz', 'Engine Oil 10W-40 (1L)', '₱1,110.00'])
            ->assertDontSee('Gross profit')->assertDontSee('₱230.00');
        $this->actingAs($this->user('owner'))->get('/sales/168')->assertSeeInOrder(['Gross profit', '₱230.00']);
        $this->actingAs($this->user('maricel'));
        $this->get('/sales')->assertSee('SR-0168');
        $this->get('/sales/create')->assertSee('Receipt SR-0169');
    }

    public function test_credit_sale_adds_to_the_customer_balance_and_becomes_a_receipt(): void
    {
        $before = $this->balance(1);

        $this->sell(['payment_type' => 'credit', 'customer_id' => 1, 'items' => [['product_id' => 9, 'quantity' => 2]]])
            ->assertSessionHasNoErrors()->assertRedirect(route('sales.show', 168));

        $this->assertDatabaseHas('sales', ['id' => 168, 'payment_type' => 'credit', 'customer_id' => 1, 'tendered' => null]);
        $this->assertSame($before + 1530, $this->balance(1));
        $this->assertSame('₱1,530.00 charged to ABC Company.', $this->audit('Credit sale', 'SR-0168')->description);
        $this->get('/billing/customers/1')->assertOk()->assertSee('SR-0168');
    }

    public function test_sale_refuses_bad_input_and_roles_that_do_not_sell(): void
    {
        $this->sell(['tendered' => 10, 'items' => [['product_id' => 1, 'quantity' => 1]]])->assertSessionHasErrors('tendered');
        $this->sell(['tendered' => 1000, 'items' => [['product_id' => 999, 'quantity' => 1]]])->assertSessionHasErrors('items.0.product_id');
        $this->sell(['tendered' => 1000, 'items' => [['product_id' => 1, 'quantity' => 0]]])->assertSessionHasErrors('items.0.quantity');
        $this->sell(['payment_type' => 'credit', 'items' => [['product_id' => 1, 'quantity' => 1]]])->assertSessionHasErrors('customer_id');
        $this->assertDatabaseMissing('sales', ['id' => 168]);

        $this->actingAs($this->user('ana.reyes'));
        $this->sell(['tendered' => 1000, 'items' => [['product_id' => 1, 'quantity' => 1]]])->assertForbidden();
        $this->post('/sales/154/release', ['release' => [4 => 1]])->assertForbidden();
        $this->post('/sales/166/cancellation', ['reason' => 'x'])->assertForbidden();
        $this->assertDatabaseMissing('sales', ['id' => 168]);
        $this->assertSame(48, $this->stock(1));
    }

    public function test_short_stock_becomes_pending_and_is_released_when_stock_arrives(): void
    {
        $this->actingAs($this->user('maricel'));

        // Wiper blades: none in stock. The sale goes through, paid in full, both pending.
        $this->sell(['tendered' => 1200, 'items' => [['product_id' => 8, 'quantity' => 2], ['product_id' => 6, 'quantity' => 1]]])
            ->assertSessionHas('success', 'Sale SR-0168 of ₱1,105.00 recorded. Change: ₱95.00. 2 items are pending until stock arrives.');
        $this->assertDatabaseHas('sale_items', ['sale_id' => 168, 'product_id' => 8, 'quantity' => 2, 'released' => 0]);
        $this->assertSame(0, $this->stock(8));
        $this->assertSame(14, $this->stock(6));
        $this->assertSame(0, DB::table('stock_movements')->where('reference', 'SR-0168')->where('product_id', 8)->count());
        $this->assertSame('₱1,105.00. 2 Wiper Blade 22" pending until stock arrives.', $this->audit('Cash sale with pending items', 'SR-0168')->description);
        $this->assertSame(SaleStatus::PartiallyReleased, app(SaleService::class)->find(168)->status);

        // Nothing to hand over yet.
        $this->post('/sales/168/release', ['release' => [8 => 1]])->assertSessionHasErrors('release.8');

        // Delivery DR-0032 brings 10 (owner receives it).
        $this->actingAs($this->user('owner'));
        $this->post('/purchasing/deliveries', [
            'order_id' => 62, 'date' => today()->toDateString(), 'invoice' => 'INV-B-8900', 'invoice_total' => 2800,
            'lines' => [8 => ['accepted' => 10, 'rejected' => 0, 'unit_cost' => 280]],
        ])->assertSessionHasNoErrors();
        $this->assertSame(10, $this->stock(8));

        $this->actingAs($this->user('maricel'));
        $this->post('/sales/168/release', ['release' => [8 => 3]])->assertSessionHasErrors('release.8');
        $this->post('/sales/168/release', ['release' => [8 => 2]])
            ->assertRedirect(route('sales.show', 168))->assertSessionHas('success', '2 pending items released for SR-0168.');

        $this->assertSame(8, $this->stock(8));
        $this->assertDatabaseHas('sale_items', ['sale_id' => 168, 'product_id' => 8, 'released' => 2]);
        $this->assertDatabaseHas('sale_releases', ['sale_id' => 168, 'product_id' => 8, 'quantity' => 2, 'released_by' => 2]);
        $this->assertDatabaseHas('stock_movements', ['product_id' => 8, 'source' => 'Sale', 'reference' => 'SR-0168', 'quantity' => -2, 'notes' => 'Pending item released']);
        $this->assertSame('2 Wiper Blade 22" handed over to the customer. Nothing is pending now.', $this->audit('Released pending items', 'SR-0168')->description);
        $this->assertSame(SaleStatus::Completed, app(SaleService::class)->find(168)->status);
        $this->get('/sales/168')->assertOk()->assertSee('Pending item released: 2 Wiper Blade 22&quot;', false);
    }

    public function test_two_sales_racing_for_the_last_items(): void
    {
        // Brake pads: 3 in stock. Both cashiers saw 3 on their screens.
        DB::enableQueryLog();
        $this->actingAs($this->user('maricel'));
        $this->sell(['tendered' => 5000, 'items' => [['product_id' => 4, 'quantity' => 3]]])->assertSessionHasNoErrors();
        $log = collect(DB::getQueryLog());
        $lock = $log->search(fn ($q) => str_contains($q['query'], 'CALL row_lock') && $q['bindings'][0] === 'products');
        $read = $log->search(fn ($q) => str_contains($q['query'], 'from "products"') && str_contains($q['query'], '"stock"'));
        $this->assertNotFalse($lock, 'The sale must lock the product rows (row_lock: SELECT … FOR UPDATE) before reading stock.');
        $this->assertLessThan($read, $lock, 'The lock comes before the stock is read.');

        $this->actingAs($this->user('owner'));
        $this->sell(['tendered' => 5000, 'items' => [['product_id' => 4, 'quantity' => 3]]])->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Sale SR-0169 of ₱3,945.00 recorded. Change: ₱1,055.00. 3 items are pending until stock arrives.');

        // The first got them all; the second is pending, and stock never went below zero.
        $this->assertSame(0, $this->stock(4));
        $this->assertDatabaseHas('sale_items', ['sale_id' => 168, 'product_id' => 4, 'released' => 3]);
        $this->assertDatabaseHas('sale_items', ['sale_id' => 169, 'product_id' => 4, 'released' => 0]);
        $this->assertSame(-3, (int) DB::table('stock_movements')->whereIn('reference', ['SR-0168', 'SR-0169'])->sum('quantity'));

        // The database refuses negative stock whatever the code does.
        $this->expectException(QueryException::class);
        $this->asFixtures(fn () => DB::table('products')->where('id', 4)->update(['stock' => -1]));
    }

    public function test_credit_hold_blocks_credit_until_the_owner_allows_one_sale(): void
    {
        $sale = ['payment_type' => 'credit', 'customer_id' => 2, 'items' => [['product_id' => 1, 'quantity' => 1]]];
        $this->actingAs($this->user('maricel'));
        $this->sell($sale)->assertSessionHasErrors(['customer_id' => 'Rizal Trucking is on credit hold (₱22,350.00 overdue). Take cash, or ask the owner to allow one credit sale.']);
        $this->post('/billing/customers/2/credit-exception')->assertForbidden();

        $this->actingAs($this->user('owner'));
        $this->post('/billing/customers/1/credit-exception')->assertSessionHas('error', 'ABC Company is not on credit hold, so no exception is needed.');
        $this->post('/billing/customers/2/credit-exception')->assertRedirect(route('billing.customers.show', 2))
            ->assertSessionHas('success', 'Rizal Trucking may buy on credit once more. The next credit sale uses it up.');
        $this->assertDatabaseHas('customers', ['id' => 2, 'credit_exception_by' => 1]);
        $this->assertSame(AuditEvent::Approved->value, $this->audit('Allowed credit while on hold', 'Rizal Trucking')->event);
        $this->get('/billing/customers/2')->assertSee('allowed one more credit sale');

        $before = $this->balance(2);
        $this->actingAs($this->user('maricel'));
        $this->sell($sale)->assertSessionHasNoErrors()->assertRedirect(route('sales.show', 168));
        $this->assertSame($before + 300, $this->balance(2));
        $this->assertDatabaseHas('customers', ['id' => 2, 'credit_exception_at' => null]);
        $this->assertStringEndsWith('Credit-hold exception used (₱22,350.00 overdue).', $this->audit('Credit sale', 'SR-0168')->description);

        // Used up: the next credit sale is refused again.
        $this->sell($sale)->assertSessionHasErrors('customer_id');
        $this->assertDatabaseMissing('sales', ['id' => 169]);
    }

    public function test_discounts_need_a_reason_and_the_owner(): void
    {
        $items = ['tendered' => 1000, 'items' => [['product_id' => 6, 'quantity' => 2]]]; // ₱750.00

        $this->actingAs($this->user('maricel'));
        $this->sell($items + ['discount' => 50, 'discount_reason' => 'Loyal customer'])
            ->assertSessionHasErrors(['discount' => "A discount needs the owner's approval. Ask the owner, then tick the box."]);
        $this->sell($items + ['discount' => 50, 'owner_approved' => '1'])->assertSessionHasErrors('discount_reason');
        $this->sell($items + ['discount' => 750, 'discount_reason' => 'x', 'owner_approved' => '1'])->assertSessionHasErrors('discount');

        $this->sell($items + ['discount' => 50, 'discount_reason' => 'Loyal customer', 'owner_approved' => '1'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Sale SR-0168 of ₱700.00 recorded. Change: ₱300.00.');
        $this->assertDatabaseHas('sales', ['id' => 168, 'discount' => 50, 'discount_reason' => 'Loyal customer', 'discount_approved_by' => null]);
        $audit = $this->audit('Discount given', 'SR-0168');
        $this->assertSame('Loyal customer', $audit->reason);
        $this->assertStringEndsWith('The owner approved it at the counter.', $audit->description);
        $this->get('/sales/168')->assertSee('approved by the owner, at the counter');

        // The owner's own discount is approved by the owner.
        $this->actingAs($this->user('owner'));
        $this->sell($items + ['discount' => 10, 'discount_reason' => 'Rounded down'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sales', ['id' => 169, 'discount' => 10, 'discount_approved_by' => 1]);
        $this->assertSame(AuditEvent::Approved->value, $this->audit('Approved discount', 'SR-0169')->event);
    }

    public function test_cancellation_waits_for_the_owner_then_restocks_and_clears_the_charge(): void
    {
        $this->post('/sales', ['payment_type' => 'credit', 'customer_id' => 1, 'items' => [['product_id' => 7, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $charged = $this->balance(1);
        $this->assertSame(28, $this->stock(7));

        $this->actingAs($this->user('maricel'));
        $this->post('/sales/168/cancellation', ['reason' => 'Wrong customer'])
            ->assertSessionHas('success', "Cancellation of SR-0168 requested. It waits for the owner's approval.");
        $this->assertDatabaseHas('sales', ['id' => 168, 'cancel_requested_by' => 2, 'cancel_reason' => 'Wrong customer', 'cancel_approved' => null]);
        $this->assertSame(SaleStatus::CancelRequested, app(SaleService::class)->find(168)->status);
        $this->assertSame(28, $this->stock(7)); // nothing moves until the owner decides
        $this->assertSame('Wrong customer', $this->audit('Requested sale cancellation', 'SR-0168')->reason);

        // Only the owner approves.
        $this->post('/sales/168/cancellation/approve')->assertForbidden();
        $this->post('/sales/168/cancellation/reject', ['reason' => 'x'])->assertForbidden();
        $this->post('/sales/168/cancellation', ['reason' => 'Again'])->assertSessionHas('error');

        $this->actingAs($this->user('owner'));
        $this->post('/sales/168/cancellation/approve')->assertRedirect(route('sales.show', 168))
            ->assertSessionHas('success', "SR-0168 cancelled. Released items go back to stock. Its charge is removed from ABC Company's account.");

        $this->assertSame(30, $this->stock(7));
        $this->assertDatabaseHas('stock_movements', ['product_id' => 7, 'type' => 'stock_in', 'source' => 'Sale cancelled', 'reference' => 'SR-0168', 'quantity' => 2, 'unit_cost' => 420]);
        $this->assertDatabaseHas('sales', ['id' => 168, 'cancel_decided_by' => 1, 'cancel_approved' => true]);
        $this->assertSame($charged - 1090, $this->balance(1));
        $audit = $this->audit('Approved sale cancellation', 'SR-0168');
        $this->assertSame(AuditEvent::Voided->value, $audit->event);
        $this->assertEquals([['field' => 'Status', 'old' => 'Cancellation requested', 'new' => 'Cancelled']], json_decode($audit->changes, true));
        $this->assertSame(SaleStatus::Cancelled, app(SaleService::class)->find(168)->status);

        // A cancelled sale takes no returns and no second decision.
        $this->post('/sales/168/cancellation/approve')->assertSessionHas('error');
        $this->post('/sales/returns', ['sale_id' => 168, 'reason' => 'x', 'items' => [7 => ['quantity' => 1, 'condition' => 'sellable', 'resolution' => 'refund']]])
            ->assertSessionHas('error');
    }

    public function test_rejected_cancellation_keeps_the_sale_with_the_reason(): void
    {
        $this->post('/sales/165/cancellation/reject')->assertSessionHasErrors('reason');
        $this->post('/sales/165/cancellation/reject', ['reason' => 'The customer paid and left.'])
            ->assertSessionHas('success', 'Cancellation of SR-0165 rejected. The sale stands.');

        $this->assertDatabaseHas('sales', ['id' => 165, 'cancel_approved' => false, 'cancel_decision_reason' => 'The customer paid and left.', 'cancel_decided_by' => 1]);
        $this->assertSame(AuditEvent::Rejected->value, $this->audit('Rejected sale cancellation', 'SR-0165')->event);
        $this->assertSame(SaleStatus::Completed, app(SaleService::class)->find(165)->status);
        $this->get('/sales/165')->assertSee('Cancellation rejected: The customer paid and left.');
    }

    public function test_returns_restock_sellable_items_and_exchanges_take_from_stock(): void
    {
        $this->actingAs($this->user('maricel'));
        $this->sell(['tendered' => 1000, 'items' => [['product_id' => 6, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame(13, $this->stock(6));

        // One back unopened: refunded, back to stock.
        $this->post('/sales/returns', ['sale_id' => 168, 'reason' => 'Wrong size', 'items' => [6 => ['quantity' => 1, 'condition' => 'sellable', 'resolution' => 'refund']]])
            ->assertRedirect(route('sales.returns.show', 14))->assertSessionHas('success', 'Return RT-0014 recorded for SR-0168. Refund ₱375.00 in cash.');
        $this->assertSame(14, $this->stock(6));
        $this->assertDatabaseHas('sale_returns', ['id' => 14, 'sale_id' => 168, 'processed_by' => 2, 'reason' => 'Wrong size']);
        $this->assertDatabaseHas('sale_return_items', ['sale_return_id' => 14, 'product_id' => 6, 'quantity' => 1, 'condition' => 'sellable', 'resolution' => 'refund']);
        $this->assertDatabaseHas('stock_movements', ['product_id' => 6, 'source' => 'Sales return', 'reference' => 'RT-0014', 'quantity' => 1]);
        $this->assertSame('1 Air Filter from SR-0168. ₱375.00 refunded in cash. Sellable: 1 back to stock.', $this->audit('Return', 'RT-0014')->description);

        // The other one damaged: swapped for a new one from stock.
        $this->post('/sales/returns', ['sale_id' => 168, 'reason' => 'Torn', 'items' => [6 => ['quantity' => 1, 'condition' => 'damaged', 'resolution' => 'exchange']]])
            ->assertSessionHas('success', 'Return RT-0015 recorded for SR-0168. 1 item exchanged from stock.');
        $this->assertSame(13, $this->stock(6));
        $this->assertDatabaseHas('stock_movements', ['product_id' => 6, 'source' => 'Exchange', 'reference' => 'RT-0015', 'quantity' => -1]);
        $this->assertSame(AuditEvent::Created->value, $this->audit('Exchange', 'RT-0015')->event);

        // Nothing left to return, and a sale with returns cannot be cancelled.
        $this->post('/sales/returns', ['sale_id' => 168, 'reason' => 'Again', 'items' => [6 => ['quantity' => 1, 'condition' => 'sellable', 'resolution' => 'refund']]])
            ->assertSessionHasErrors('items.6.quantity');
        $this->post('/sales/168/cancellation', ['reason' => 'x'])->assertSessionHasErrors('reason');

        $this->get('/sales/returns')->assertSee('RT-0015')->assertSee('RT-0014');
        $this->get('/sales/returns/14')->assertOk()->assertSee('Wrong size');

        // Roles without returns are refused.
        $this->actingAs($this->user('ana.reyes'));
        $this->post('/sales/returns', ['sale_id' => 168, 'reason' => 'x', 'items' => [6 => ['quantity' => 1, 'condition' => 'sellable', 'resolution' => 'refund']]])->assertForbidden();
        $this->assertDatabaseMissing('sale_returns', ['id' => 16]);
    }

    public function test_a_credit_sale_refund_is_credited_to_the_account(): void
    {
        $before = $this->balance(1);
        $this->sell(['payment_type' => 'credit', 'customer_id' => 1, 'items' => [['product_id' => 2, 'quantity' => 2]]])->assertSessionHasNoErrors();
        $this->assertSame($before + 640, $this->balance(1));

        $this->post('/sales/returns', ['sale_id' => 168, 'reason' => 'Not needed', 'items' => [2 => ['quantity' => 1, 'condition' => 'sellable', 'resolution' => 'refund']]])
            ->assertSessionHas('success', "Return RT-0014 recorded for SR-0168. Refund ₱320.00 (credited to ABC Company's account).");
        $this->assertSame($before + 320, $this->balance(1));
    }

    public function test_late_returns_need_the_owner(): void
    {
        $late = ['sale_id' => 130, 'reason' => 'Late', 'items' => [2 => ['quantity' => 1, 'condition' => 'sellable', 'resolution' => 'refund']]];
        $this->post('/sales/returns', $late)->assertSessionHasErrors('owner_approved');
        $this->post('/sales/returns', $late + ['owner_approved' => '1'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('sale_returns', ['id' => 14, 'sale_id' => 130, 'owner_approved' => true]);
        $this->assertStringEndsWith('Past the return period: the owner approved it.', $this->audit('Return', 'RT-0014')->description);
    }

    public function test_customers_are_added_and_edited_with_an_audit_trail(): void
    {
        $form = ['name' => 'Dela Paz Motors', 'contact_person' => 'Nora Dela Paz', 'phone' => '0917 555 0222', 'owner_approved' => '1'];

        // Neither the cashier nor the inventory role adds customers (the inventory role has no billing, Dec 2026).
        foreach (['maricel', 'ana.reyes'] as $user) {
            $this->actingAs($this->user($user));
            $this->post('/billing/customers', $form)->assertForbidden();
        }

        $this->actingAs($this->user('owner'));
        $this->post('/billing/customers', ['owner_approved' => '0'] + $form)->assertSessionHasErrors('owner_approved');
        $this->post('/billing/customers', ['name' => 'abc company'] + $form)->assertSessionHasErrors(['name' => 'A customer with this name already exists.']);
        $this->post('/billing/customers', ['phone' => ''] + $form)->assertSessionHasErrors('phone');

        $this->post('/billing/customers', $form)->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Dela Paz Motors added as a trusted customer. They can buy on credit now.');
        $customer = DB::table('customers')->where('name', 'Dela Paz Motors')->first();
        $this->assertSame(1, (int) $customer->approved_by);
        $this->assertSame(1, (int) $customer->added_by);
        $this->assertSame($this->databaseNow()->toDateString(), (string) $customer->approved_on);
        $this->assertStringNotContainsString('Owner approval confirmed by', $this->audit('Added trusted customer', 'Dela Paz Motors')->description);
        $this->get("/billing/customers/{$customer->id}")->assertOk()->assertSee('by Store Owner');

        $this->put("/billing/customers/{$customer->id}", ['phone' => '0917 555 0333'] + $form)
            ->assertRedirect(route('billing.customers.show', $customer->id))->assertSessionHas('success', 'Dela Paz Motors updated.');
        $this->assertDatabaseHas('customers', ['id' => $customer->id, 'phone' => '09175550333']);
        $this->assertEquals([['field' => 'Phone', 'old' => '09175550222', 'new' => '09175550333']],
            json_decode($this->audit('Edited customer', 'Dela Paz Motors')->changes, true));
        $this->put('/billing/customers/1', ['name' => 'Dela Paz Motors'] + $form)->assertSessionHasErrors('name');

        // The new customer can buy on credit at once.
        $this->actingAs($this->user('maricel'));
        $this->get('/sales/create')->assertSee('Dela Paz Motors');
        $this->sell(['payment_type' => 'credit', 'customer_id' => $customer->id, 'items' => [['product_id' => 1, 'quantity' => 1]]])->assertSessionHasNoErrors();

        // The owner's own entry is the approval.
        $this->actingAs($this->user('owner'));
        $this->post('/billing/customers', ['name' => 'Ocampo Fleet'] + $form)->assertSessionHasNoErrors();
        $this->assertDatabaseHas('customers', ['name' => 'Ocampo Fleet', 'approved_by' => 1]);

        // The database keeps names unique whatever the capitals.
        $this->expectException(QueryException::class);
        $this->asFixtures(fn () => DB::table('customers')->insert(['name' => 'OCAMPO FLEET', 'phone' => '1', 'approved_on' => today()]));
    }
}
