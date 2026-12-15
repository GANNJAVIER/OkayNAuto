<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Purchasing module: screens render from the seeded records, forms validate,
 * and write actions save (backend phase 2; PurchasingSavingTest checks the saves).
 */
class PurchasingPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public static function pages(): array
    {
        $uris = [
            '/purchasing/purchase-orders', '/purchasing/purchase-orders/create', '/purchasing/purchase-orders/57',
            '/purchasing/deliveries', '/purchasing/deliveries/create', '/purchasing/deliveries/create?order=62', '/purchasing/deliveries/29',
            '/purchasing/supplier-returns', '/purchasing/supplier-returns/create', '/purchasing/supplier-returns/create?delivery=DR-0029',
            '/purchasing/supplier-returns/4',
        ];

        return array_combine($uris, array_map(fn ($uri) => [$uri], $uris));
    }

    #[DataProvider('pages')]
    public function test_page_renders(string $uri): void
    {
        $this->get($uri)->assertOk()->assertDontSee('This screen is not built yet');
    }

    public function test_unknown_records_are_not_found(): void
    {
        $this->get('/purchasing/purchase-orders/999')->assertNotFound();
        $this->get('/purchasing/deliveries/999')->assertNotFound();
        $this->get('/purchasing/supplier-returns/999')->assertNotFound();
    }

    public function test_order_list_and_filters(): void
    {
        $this->get('/purchasing/purchase-orders')
            ->assertOk()
            ->assertSeeInOrder(['PO-0062', 'PO-0061', 'PO-0045'])
            ->assertSee('Awaiting delivery')
            ->assertSee('Partially delivered');

        $this->get('/purchasing/purchase-orders?status=cancelled')
            ->assertOk()
            ->assertSee('PO-0059')
            ->assertDontSee('PO-0062');

        $this->get('/purchasing/purchase-orders?supplier=2')
            ->assertOk()
            ->assertSee('PO-0062')
            ->assertDontSee('PO-0060');

        $this->get('/purchasing/purchase-orders?q=nothing-matches')->assertOk()->assertDontSee('PO-0062');
    }

    public function test_order_details(): void
    {
        $this->get('/purchasing/purchase-orders/57')
            ->assertOk()
            ->assertSee('PO-0057')
            ->assertSee('DR-0028')
            ->assertSee('Kalayaan', false);

        $this->get('/purchasing/purchase-orders/59')
            ->assertOk()
            ->assertSee('Northstar has no engine oil until January.');
    }

    public function test_new_order_prefills_from_supplier_and_products(): void
    {
        $this->get('/purchasing/purchase-orders/create?supplier=2&product[]=8&product[]=4')
            ->assertOk()
            ->assertSee('PO-0063')
            ->assertSee('lines[0][product_id]', false)
            ->assertSee('lines[1][product_id]', false);
    }

    public function test_new_order_validates(): void
    {
        $this->post('/purchasing/purchase-orders', [])
            ->assertSessionHasErrors(['supplier_id' => 'Choose the supplier.', 'lines' => 'Add at least one product.']);

        $this->post('/purchasing/purchase-orders', [
            'supplier_id' => 2, 'expected' => '2026-12-01',
            'lines' => [['product_id' => 8, 'quantity' => 1, 'unit_cost' => 280], ['product_id' => 8, 'quantity' => 0, 'unit_cost' => 280]],
        ])->assertSessionHasErrors(['lines.1.product_id', 'lines.1.quantity']);

        // Pasig River sells only brake pads.
        $this->post('/purchasing/purchase-orders', [
            'supplier_id' => 8, 'lines' => [['product_id' => 1, 'quantity' => 1, 'unit_cost' => 230]],
        ])->assertSessionHasErrors(['lines' => "Pasig River Brake & Clutch Supply doesn't sell Engine Oil 10W-40 (1L). Remove it, or add it to the supplier's products on the supplier's page first."]);

        $this->post('/purchasing/purchase-orders', [
            'supplier_id' => 2, 'expected' => today()->addDays(3)->toDateString(),
            'lines' => [['product_id' => 8, 'quantity' => 10, 'unit_cost' => 280]],
        ])->assertSessionHasNoErrors()
            ->assertRedirect(route('purchasing.orders.show', 63))
            ->assertSessionHas('success', 'PO-0063 ordered from Bayview Auto Parts Distributor (₱2,800.00). Nothing is paid now: the invoice goes to Accounts Payable when the delivery is received.');

        // The expected delivery is always a week after ordering; a date sent along is ignored.
        $this->assertSame(today()->addWeek()->toDateString(), substr((string) DB::table('purchase_orders')->where('id', 63)->value('expected'), 0, 10));
    }

    public function test_cancel_order_rules(): void
    {
        $this->post('/purchasing/purchase-orders/62/cancel', [])->assertSessionHasErrors(['reason']);

        $this->post('/purchasing/purchase-orders/62/cancel', ['reason' => 'Found a cheaper supplier.'])
            ->assertRedirect(route('purchasing.orders.show', 62))
            ->assertSessionHas('success', 'PO-0062 cancelled.');

        $this->post('/purchasing/purchase-orders/57/cancel', ['reason' => 'Batteries no longer needed.'])
            ->assertSessionHas('success', 'The 4 items still outstanding on PO-0057 were closed.');

        $this->from('/purchasing/purchase-orders/58')
            ->post('/purchasing/purchase-orders/58/cancel', ['reason' => 'x'])
            ->assertRedirect('/purchasing/purchase-orders/58')
            ->assertSessionHas('error');
    }

    public function test_delivery_list_and_filters(): void
    {
        $this->get('/purchasing/deliveries')
            ->assertOk()
            ->assertSeeInOrder(['DR-0031', 'DR-0030', 'DR-0029']);

        $this->get('/purchasing/deliveries?rejects=1')
            ->assertOk()
            ->assertSee('DR-0029')
            ->assertSee('DR-0030')
            ->assertDontSee('DR-0031');

        $this->get('/purchasing/deliveries?from=2026-12-06&to=2026-12-06')
            ->assertOk()
            ->assertSee('DR-0031')
            ->assertDontSee('DR-0029');
    }

    public function test_receive_delivery_shows_packs(): void
    {
        // PO-0062: 10 wipers to arrive, sold in boxes of 10; brake pads have no packs.
        $this->withoutVite()->get('/purchasing/deliveries/create?order=62')
            ->assertOk()
            ->assertSeeInOrder(['Wiper Blade 22"', '1 box = 10 pieces', '1 box', 'Brake Pads (Front)'])
            ->assertDontSee('1 box = 4');
    }

    public function test_receive_delivery_validates(): void
    {
        $this->post('/purchasing/deliveries', ['order_id' => 58])
            ->assertRedirect(route('purchasing.deliveries.create'))
            ->assertSessionHas('error');

        $valid = [
            'order_id' => 62, 'date' => '2026-12-07', 'invoice' => 'INV-B-8900', 'invoice_total' => 7000,
            'lines' => [8 => ['accepted' => 10, 'rejected' => 0, 'unit_cost' => 280], 4 => ['accepted' => 4, 'rejected' => 0, 'unit_cost' => 1050]],
        ];

        $this->post('/purchasing/deliveries', ['invoice' => 'INV-B-8812'] + $valid)
            ->assertSessionHasErrors(['invoice' => 'This invoice is already recorded in Accounts Payable.']);

        $this->post('/purchasing/deliveries', ['lines' => [8 => ['accepted' => 9, 'rejected' => 2, 'unit_cost' => 280]]] + $valid)
            ->assertSessionHasErrors(['lines.8.accepted', 'lines.8.reject_reason']);

        $this->post('/purchasing/deliveries', ['lines' => [8 => ['accepted' => 0, 'rejected' => 0, 'unit_cost' => 280]]] + $valid)
            ->assertSessionHasErrors(['lines']);

        $this->post('/purchasing/deliveries', ['invoice_total' => 7100] + $valid)
            ->assertSessionHasErrors(['adjustment_note']);

        $this->post('/purchasing/deliveries', $valid)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('purchasing.orders.show', 62))
            ->assertSessionHas('success', 'DR-0032 received: 14 accepted. ₱7,000.00 added to Accounts Payable, due Jan 06, 2027.');
    }

    public function test_supplier_return_rules(): void
    {
        $this->post('/purchasing/supplier-returns', ['delivery_id' => 29])
            ->assertSessionHasErrors(['reason', 'resolution', 'items']);

        $this->post('/purchasing/supplier-returns', ['delivery_id' => 29, 'reason' => 'Torn', 'resolution' => 'credit', 'items' => [4 => 99]])
            ->assertSessionHasErrors(['items.4']);

        $this->post('/purchasing/supplier-returns', ['delivery_id' => 29, 'reason' => 'Torn filter paper', 'resolution' => 'replacement', 'items' => [6 => 1]])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('purchasing.returns.show', 5))
            ->assertSessionHas('success', 'SRN-0005 recorded: 1 item back to Southpoint Motorworks Supply.');

        $this->post('/purchasing/supplier-returns/4/replaced')
            ->assertRedirect(route('purchasing.returns.show', 4))
            ->assertSessionHas('success', 'Replacement for SRN-0004 received: 1 item back in stock.');

        $this->from('/purchasing/supplier-returns/3')
            ->post('/purchasing/supplier-returns/3/replaced')
            ->assertSessionHas('error');
    }

    #[DataProvider('listPages')]
    public function test_list_preview_states(string $uri): void
    {
        $this->get("$uri?preview=empty")->assertOk();
        $this->get("$uri?preview=error")->assertOk()->assertSee('Try again');
    }

    public static function listPages(): array
    {
        $uris = ['/purchasing/purchase-orders', '/purchasing/deliveries', '/purchasing/supplier-returns'];

        return array_combine($uris, array_map(fn ($uri) => [$uri], $uris));
    }
}
