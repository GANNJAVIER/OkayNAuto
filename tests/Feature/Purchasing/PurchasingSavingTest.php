<?php

namespace Tests\Feature\Purchasing;

use App\Enums\AuditEvent;
use App\Services\Suppliers\SupplierCostService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Backend phase 2: purchase orders, deliveries, supplier returns and supplier
 * payments are saved in PostgreSQL. Each form: it saves, it refuses bad input,
 * the wrong role is refused, and the audit entry is written.
 *
 * Sample accounts: the owner orders (purchasing_orders is owner-only), ana.reyes
 * receives and returns (inventory_stock) and pays suppliers (purchasing_manage),
 * maricel (cashier) does none of these.
 */
class PurchasingSavingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function audit(string $action, string $reference): object
    {
        $row = DB::table('audit_logs')->where('action', $action)->where('reference', $reference)->first();
        $this->assertNotNull($row, "No audit entry \"$action\" for $reference.");

        return $row;
    }

    private function stock(int $productId): int
    {
        return (int) DB::table('products')->where('id', $productId)->value('stock');
    }

    /**
     * PO-0062 (Bayview): 10 wiper blades at ₱280 and 4 brake pads at ₱1,050, nothing received yet.
     * The invoice (₱6,050) is for everything delivered; the rejected brake pad (₱1,050) goes back
     * with the agent, so ₱5,000 is payable.
     */
    private function receiveOn62(array $override = []): TestResponse
    {
        return $this->post('/purchasing/deliveries', $override + [
            'order_id' => 62, 'date' => today()->toDateString(), 'invoice' => 'INV-B-8900', 'invoice_total' => 6050,
            'lines' => [
                8 => ['accepted' => 10, 'rejected' => 0, 'unit_cost' => 290],
                4 => ['accepted' => 2, 'rejected' => 1, 'reject_reason' => 'damaged', 'unit_cost' => 1050],
            ],
        ]);
    }

    public function test_new_order_saves_with_audit_and_shows_everywhere(): void
    {
        // The expected date is set from today and the database refuses one in the past.
        Carbon::setTestNow($this->databaseNow());

        $this->post('/purchasing/purchase-orders', [
            'supplier_id' => 3, 'expected' => today()->addDays(2)->toDateString(), 'notes' => 'Call before delivering.',
            'lines' => [['product_id' => 1, 'quantity' => 12, 'unit_cost' => 230], ['product_id' => 6, 'quantity' => 5, 'unit_cost' => 280]],
        ])->assertSessionHasNoErrors()->assertRedirect(route('purchasing.orders.show', 63))
            ->assertSessionHas('success', 'PO-0063 ordered from Southpoint Motorworks Supply (₱4,160.00). Nothing is paid now: the invoice goes to Accounts Payable when the delivery is received.');

        $this->assertDatabaseHas('purchase_orders', ['id' => 63, 'supplier_id' => 3, 'ordered_by' => 1, 'notes' => 'Call before delivering.', 'cancelled_at' => null]);
        $this->assertSame(2, DB::table('purchase_order_lines')->where('purchase_order_id', 63)->count());
        $this->assertSame(AuditEvent::Created->value, $this->audit('Created purchase order', 'PO-0063')->event);

        $this->get('/purchasing/purchase-orders/63')->assertOk()->assertSeeInOrder(['PO-0063', 'Southpoint Motorworks Supply', 'Awaiting delivery']);
        $this->get('/purchasing/purchase-orders')->assertSee('PO-0063');
        $this->get('/suppliers/3')->assertSee('PO-0063');
        $this->get('/purchasing/deliveries/create?order=63')->assertOk()->assertSee('PO-0063');
        $this->get('/purchasing/purchase-orders/create')->assertSee('PO-0064');
    }

    public function test_only_the_owner_orders_until_the_client_decides(): void
    {
        foreach (['ana.reyes', 'maricel'] as $user) {
            $this->actingAs($this->user($user));
            $this->post('/purchasing/purchase-orders', ['supplier_id' => 3, 'lines' => [['product_id' => 1, 'quantity' => 1, 'unit_cost' => 1]]])->assertForbidden();
            $this->post('/purchasing/purchase-orders/62/cancel', ['reason' => 'x'])->assertForbidden();
        }
        $this->assertDatabaseMissing('purchase_orders', ['id' => 63]);
        $this->assertDatabaseHas('purchase_orders', ['id' => 62, 'cancelled_at' => null]);
    }

    public function test_cancel_and_close_keep_the_order_with_the_reason(): void
    {
        $this->post('/purchasing/purchase-orders/62/cancel', ['reason' => 'Found a cheaper supplier.'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('purchase_orders', ['id' => 62, 'cancelled_by' => 1, 'cancel_reason' => 'Found a cheaper supplier.']);
        $audit = $this->audit('Cancelled purchase order', 'PO-0062');
        $this->assertSame(AuditEvent::Voided->value, $audit->event);
        $this->assertSame('Found a cheaper supplier.', $audit->reason);
        $this->get('/purchasing/purchase-orders/62')->assertSee('Cancelled');

        // PO-0057 arrived in part: closing it stops the 4 batteries still owed.
        $this->post('/purchasing/purchase-orders/57/cancel', ['reason' => 'Batteries no longer needed.'])->assertSessionHasNoErrors();
        $this->audit('Closed rest of purchase order', 'PO-0057');
        $this->get('/purchasing/purchase-orders/57')->assertSee('Closed short');

        // Nothing is left to cancel now.
        $this->from('/purchasing/purchase-orders/62')->post('/purchasing/purchase-orders/62/cancel', ['reason' => 'Again'])->assertSessionHas('error');
    }

    public function test_a_delivery_raises_stock_cost_and_payables_in_one_save(): void
    {
        $this->actingAs($this->user('ana.reyes'));
        $wipers = $this->stock(8);
        $pads = $this->stock(4);

        $this->receiveOn62()->assertSessionHasNoErrors()->assertRedirect(route('purchasing.orders.show', 62))
            ->assertSessionHas('success', 'DR-0032 received: 12 accepted, 1 rejected and returned to the agent. ₱5,000.00 added to Accounts Payable, due '
                .today()->addDays(30)->format('M d, Y').'.');

        // Stock: only accepted items, through the ledger.
        $this->assertSame($wipers + 10, $this->stock(8));
        $this->assertSame($pads + 2, $this->stock(4));
        $this->assertDatabaseHas('stock_movements', ['product_id' => 8, 'type' => 'stock_in', 'source' => 'Delivery', 'reference' => 'DR-0032', 'quantity' => 10, 'unit_cost' => 290, 'user_id' => 4]);
        $this->assertDatabaseHas('stock_movements', ['product_id' => 4, 'reference' => 'DR-0032', 'quantity' => 2, 'notes' => '1 rejected: damaged or leaking']);

        // Cost: wipers came at ₱290 instead of ₱280; the product's cost and price history follow.
        $this->assertDatabaseHas('products', ['id' => 8, 'cost' => 290]);
        $this->assertDatabaseHas('product_prices', ['product_id' => 8, 'change' => 'Cost changed', 'cost' => 290, 'note' => 'Delivery DR-0032 from Bayview Auto Parts Distributor']);
        $this->app->forgetScopedInstances();
        $offer = app(SupplierCostService::class)->costsByProduct()->firstWhere('id', 8)->offers->firstWhere('supplier_id', 2);
        $this->assertEquals(290, $offer->cost);

        // Accounts Payable: the invoice less the rejected pad sent back with the agent, due after Bayview's 30 days.
        $invoice = DB::table('supplier_invoices')->where('delivery_id', 32)->first();
        $this->assertSame('INV-B-8900', $invoice->invoice);
        $this->assertEquals(5000, $invoice->amount);
        $this->get("/suppliers/payables/{$invoice->id}")->assertOk()->assertSee('INV-B-8900')->assertSee('₱5,000.00');
        $this->get('/suppliers/payables')->assertSee('INV-B-8900');

        $changes = collect(json_decode($this->audit('Received delivery', 'DR-0032')->changes, true))->pluck('new', 'field');
        $this->assertSame(['12', '1', '₱6,050.00', '− ₱1,050.00', '₱5,000.00', '₱290.00'],
            [$changes['Accepted'], $changes['Rejected'], $changes['Invoice total'], $changes['Rejected, returned to the agent'], $changes['Payable'], $changes['Cost of Wiper Blade 22"']]);

        // The order shows it: one brake pad is still to come.
        $this->get('/purchasing/purchase-orders/62')->assertSee('Partially delivered')->assertSee('DR-0032');
        $this->get('/purchasing/deliveries')->assertSee('DR-0032');
        $this->get('/purchasing/deliveries/32')->assertOk()->assertSee('INV-B-8900')
            ->assertSeeInOrder(['1 rejected, returned to the agent', 'not payable: ₱1,050.00', 'Payable to Bayview', '₱5,000.00']);
    }

    public function test_a_rejected_item_goes_back_with_the_agent_and_is_not_payable(): void
    {
        // 4 wipers on the invoice at ₱280 (₱1,120); 1 is damaged and handed back, so ₱840 is owed.
        $line = [8 => ['accepted' => 3, 'rejected' => 1, 'reject_reason' => 'damaged', 'unit_cost' => 280]];

        // The invoice must cover the rejected item too.
        $this->receiveOn62(['invoice_total' => 200, 'adjustment_note' => 'x', 'lines' => $line])->assertSessionHasErrors('invoice_total');

        $this->receiveOn62(['invoice_total' => 1120, 'lines' => $line])->assertSessionHasNoErrors();
        $this->assertEquals(840, DB::table('supplier_invoices')->where('delivery_id', 32)->value('amount'));
        $this->assertDatabaseHas('supplier_invoices', ['delivery_id' => 32, 'adjustment_note' => null]);
        $this->assertDatabaseMissing('supplier_payments', ['supplier_invoice_id' => DB::table('supplier_invoices')->where('delivery_id', 32)->value('id')]);
        $this->assertDatabaseHas('stock_movements', ['reference' => 'DR-0032', 'product_id' => 8, 'quantity' => 3]);
    }

    public function test_delivery_refuses_more_than_outstanding_and_wrong_roles(): void
    {
        $this->receiveOn62(['lines' => [8 => ['accepted' => 11, 'rejected' => 0, 'unit_cost' => 280]]])->assertSessionHasErrors('lines.8.accepted');
        $this->receiveOn62(['date' => today()->addDay()->toDateString()])->assertSessionHasErrors('date');
        $this->receiveOn62(['invoice' => 'inv-b-8812'])->assertSessionHasErrors(['invoice' => 'This invoice is already recorded in Accounts Payable.']);
        $this->assertDatabaseMissing('deliveries', ['id' => 32]);

        $this->actingAs($this->user('maricel'));
        $this->receiveOn62()->assertForbidden();
        $this->assertSame(0, $this->stock(8));
    }

    public function test_invoice_numbers_are_unique_per_supplier(): void
    {
        // Northstar's INV-A-1207 number may also be used by Bayview.
        $this->receiveOn62(['invoice' => 'INV-A-1207'])->assertSessionHasNoErrors();

        $this->expectException(QueryException::class);
        $this->asFixtures(fn () => DB::table('supplier_invoices')->insert(['delivery_id' => 31, 'supplier_id' => 2, 'invoice' => 'inv-b-8900', 'invoice_date' => '2026-12-07', 'amount' => 1]));
    }

    public function test_received_order_takes_no_more_deliveries(): void
    {
        $this->receiveOn62(['invoice_total' => 7000, 'lines' => [
            8 => ['accepted' => 10, 'rejected' => 0, 'unit_cost' => 280], 4 => ['accepted' => 3, 'rejected' => 1, 'reject_reason' => 'damaged', 'unit_cost' => 1050],
        ]])->assertSessionHasNoErrors();
        $this->get('/purchasing/purchase-orders/62')->assertSee('Delivered');

        $this->receiveOn62(['invoice' => 'INV-B-9999'])->assertRedirect(route('purchasing.deliveries.create'))->assertSessionHas('error');
        $this->assertDatabaseCount('deliveries', 10);
    }

    public function test_supplier_return_for_credit_lowers_stock_and_the_invoice(): void
    {
        $this->actingAs($this->user('ana.reyes'));
        // DR-0029 (Southpoint, invoice 4): ₱30,400 less ₱5,000 paid. Air filters cost ₱276 on it.
        $before = $this->stock(6);

        $this->post('/purchasing/supplier-returns', ['delivery_id' => 29, 'reason' => 'Torn filter paper', 'resolution' => 'credit', 'items' => [6 => 2]])
            ->assertSessionHasNoErrors()->assertRedirect(route('purchasing.returns.show', 5));

        $this->assertSame($before - 2, $this->stock(6));
        $this->assertDatabaseHas('stock_movements', ['product_id' => 6, 'type' => 'stock_out', 'source' => 'Supplier return', 'reference' => 'SRN-0005', 'quantity' => -2, 'unit_cost' => 276]);
        $this->assertDatabaseHas('supplier_return_lines', ['supplier_return_id' => 5, 'product_id' => 6, 'quantity' => 2, 'unit_cost' => 276]);
        $this->assertSame('Torn filter paper', $this->audit('Supplier return', 'SRN-0005')->reason);

        $this->get('/suppliers/payables/4')->assertSeeInOrder(['Credited for returned items', '₱552.00', 'Balance', '₱24,848.00']);
        $this->get('/purchasing/supplier-returns/5')->assertOk()->assertSee('Credited');
        $this->get('/purchasing/supplier-returns')->assertSee('SRN-0005');
    }

    public function test_credit_cannot_exceed_what_is_owed(): void
    {
        // DR-0030 (Northstar, invoice 6) is fully paid.
        $this->post('/purchasing/supplier-returns', ['delivery_id' => 30, 'reason' => 'Leaking', 'resolution' => 'credit', 'items' => [2 => 1]])
            ->assertSessionHasErrors('resolution');
        $this->assertDatabaseMissing('supplier_returns', ['id' => 5]);

        $this->post('/purchasing/supplier-returns', ['delivery_id' => 30, 'reason' => 'Leaking', 'resolution' => 'replacement', 'items' => [2 => 1]])
            ->assertSessionHasNoErrors();
    }

    public function test_replacement_puts_the_items_back_in_stock(): void
    {
        $this->actingAs($this->user('ana.reyes'));
        $before = $this->stock(4);

        $this->post('/purchasing/supplier-returns/4/replaced')->assertRedirect(route('purchasing.returns.show', 4));

        $this->assertSame($before + 1, $this->stock(4));
        $this->assertDatabaseHas('stock_movements', ['product_id' => 4, 'type' => 'stock_in', 'source' => 'Supplier replacement', 'reference' => 'SRN-0004', 'quantity' => 1]);
        $this->assertNotNull(DB::table('supplier_returns')->where('id', 4)->value('replaced_at'));
        $this->audit('Replacement received', 'SRN-0004');
        $this->get('/purchasing/supplier-returns/4')->assertSee('Replaced');

        $this->actingAs($this->user('maricel'));
        $this->post('/purchasing/supplier-returns', ['delivery_id' => 29, 'reason' => 'x', 'resolution' => 'replacement', 'items' => [6 => 1]])->assertForbidden();
    }

    public function test_supplier_payment_saves_and_lowers_the_balance(): void
    {
        $this->actingAs($this->user('ana.reyes'));

        // Invoice 1: INV-B-8701, ₱9,400, nothing paid.
        $this->post('/suppliers/payables/1/payments', ['amount' => 4000, 'paid_on' => today()->toDateString(), 'method' => 'check', 'reference' => 'MBTC 0045900', 'note' => 'Given to Jerome'])
            ->assertSessionHas('success', 'PAY-0042: payment of ₱4,000.00 recorded for INV-B-8701.');

        $this->assertDatabaseHas('supplier_payments', ['id' => 42, 'supplier_invoice_id' => 1, 'amount' => 4000, 'method' => 'check', 'reference' => 'MBTC 0045900', 'recorded_by' => 4, 'status' => 'posted']);
        $changes = collect(json_decode($this->audit('Recorded supplier payment', 'PAY-0042')->changes, true))->pluck('new', 'field');
        $this->assertSame('₱5,400.00', $changes['Balance']);

        $this->get('/suppliers/payables/1')->assertSee('PAY-0042')->assertSeeInOrder(['Balance', '₱5,400.00']);
        $this->get('/suppliers/2')->assertSee('PAY-0042');

        // Not more than the balance; cash is refused (suppliers are paid by check).
        $this->post('/suppliers/payables/1/payments', ['amount' => 5400.01, 'paid_on' => today()->toDateString(), 'method' => 'check', 'reference' => 'X'])->assertSessionHasErrors('amount');
        $this->post('/suppliers/payables/1/payments', ['amount' => 1, 'paid_on' => today()->toDateString(), 'method' => 'cash', 'reference' => 'X'])->assertSessionHasErrors('method');
        $this->assertDatabaseCount('supplier_payments', 8);

        $this->actingAs($this->user('maricel'));
        $this->post('/suppliers/payables/1/payments', ['amount' => 1, 'paid_on' => today()->toDateString(), 'method' => 'check', 'reference' => 'X'])->assertForbidden();
    }

    public function test_voided_payment_is_kept_and_owed_again(): void
    {
        // Invoice 2: INV-D-0552, ₱42,750 less PAY-0031 of ₱20,000.
        $this->post('/suppliers/payables/2/payments/PAY-0031/void', ['reason' => 'Check bounced'])->assertSessionHas('success', 'Payment PAY-0031 voided.');

        $this->assertDatabaseHas('supplier_payments', ['id' => 31, 'status' => 'voided', 'void_reason' => 'Check bounced', 'voided_by' => 1]);
        $audit = $this->audit('Voided supplier payment', 'PAY-0031');
        $this->assertSame(AuditEvent::Voided->value, $audit->event);
        $this->assertSame('Check bounced', $audit->reason);
        $this->get('/suppliers/payables/2')->assertSee('Check bounced')->assertSeeInOrder(['Balance', '₱42,750.00']);

        $this->expectException(QueryException::class);
        $this->asFixtures(fn () => DB::table('supplier_payments')->insert(['supplier_invoice_id' => 1, 'paid_on' => '2026-12-07', 'amount' => 0, 'method' => 'check', 'reference' => 'X', 'recorded_by' => 1, 'recorded_at' => now()]));
    }
}
