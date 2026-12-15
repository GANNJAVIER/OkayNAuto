<?php

namespace Tests\Feature\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Enums\SupplierReturnStatus;
use App\Services\Admin\UserService;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockMovementService;
use App\Services\Purchasing\PurchaseRecords;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierReturnService;
use App\Services\Suppliers\SupplierCostService;
use App\Services\Suppliers\SupplierService;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * Purchasing owns purchase orders, deliveries and supplier returns. Its sample
 * data must agree with Suppliers (payables), Inventory (stock movements and
 * costs) and Administration (users).
 */
class PurchasingRulesTest extends TestCase
{
    private function purchasing(): PurchaseService
    {
        return app(PurchaseService::class);
    }

    public function test_every_delivery_is_a_supplier_payable(): void
    {
        // Suppliers keeps only payments: invoice numbers, dates and amounts come from the deliveries.
        $this->assertStringNotContainsString("'invoice' => 'INV-", file_get_contents(app_path('Services/Suppliers/SupplierService.php')));

        $payables = app(SupplierService::class)->payables()->keyBy('delivery_ref');
        $deliveries = $this->purchasing()->deliveries();

        $this->assertCount($payables->count(), $deliveries, 'Every payable must come from one delivery.');
        foreach ($deliveries as $d) {
            $payable = $payables[$d->number] ?? null;
            $this->assertNotNull($payable, "{$d->number} has no payable in Suppliers.");
            $this->assertSame($d->invoice, $payable->invoice);
            $this->assertSame($d->order_number, $payable->po_ref);
            $this->assertSame($d->supplier_id, $payable->supplier_id);
            $this->assertSame(substr($d->date, 0, 10), $payable->invoice_date);
            $this->assertEquals($d->invoice_total, $payable->amount);
            $this->assertSame($payable->id, $d->payable_id);

            $order = $this->purchasing()->findOrder($d->order_id);
            $due = Carbon::parse($payable->invoice_date)->addDays($order->payment_term->days())->toDateString();
            $this->assertSame($due, $payable->due_date, "{$d->number}: due date does not follow the supplier's terms.");
        }
    }

    public function test_invoice_differences_are_explained(): void
    {
        foreach ($this->purchasing()->deliveries() as $d) {
            $this->assertEqualsWithDelta($d->goods_value + $d->adjustment, $d->invoice_total, 0.001);
            if (abs($d->adjustment) >= 0.01) {
                $this->assertNotEmpty($d->adjustment_note, "{$d->number}: the invoice differs from the goods but has no reason.");
            }
        }
    }

    public function test_december_deliveries_and_returns_match_stock_movements(): void
    {
        $movements = app(StockMovementService::class)->list();

        foreach ($this->purchasing()->deliveries(['from' => '2026-12-01']) as $d) {
            $rows = $movements->where('reference', $d->number);
            $expected = $d->lines->filter(fn ($l) => $l->accepted > 0)->mapWithKeys(fn ($l) => [$l->product_id => $l->accepted])->sortKeys()->all();

            $this->assertSame($expected, $rows->mapWithKeys(fn ($m) => [$m->product_id => $m->quantity])->sortKeys()->all(),
                "{$d->number}: stock movements differ from the accepted quantities.");
            $rows->each(fn ($m) => $this->assertSame($d->date, $m->date));
        }

        $return = app(SupplierReturnService::class)->find(4);
        $movement = $movements->firstWhere('reference', $return->number);
        $this->assertSame($return->date, $movement->date);
        $this->assertSame(-$return->quantity, $movement->quantity);
    }

    public function test_costs_follow_the_price_list_change(): void
    {
        $products = app(ProductService::class)->list()->keyBy('id');

        foreach ($this->purchasing()->deliveries() as $d) {
            foreach ($d->lines as $line) {
                $expected = $d->date >= '2026-12-06 11:30'
                    ? $products[$line->product_id]->cost
                    : round($products[$line->product_id]->cost * 0.95);
                $this->assertEquals($expected, $line->unit_cost, "{$d->number}: wrong cost for product {$line->product_id}.");
            }
        }
    }

    public function test_order_statuses_and_outstanding(): void
    {
        $orders = $this->purchasing()->orders()->keyBy('number');

        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $orders['PO-0057']->status);
        $this->assertSame(4, $orders['PO-0057']->outstanding_qty);
        $this->assertSame(PurchaseOrderStatus::Cancelled, $orders['PO-0059']->status);
        $this->assertSame(0, $orders['PO-0059']->outstanding_qty);
        $this->assertSame(PurchaseOrderStatus::Ordered, $orders['PO-0062']->status);
        $this->assertEquals(7000, $orders['PO-0062']->ordered_value);
        $this->assertSame(PurchaseOrderStatus::Received, $orders['PO-0058']->status);
        $this->assertSame(2, $orders['PO-0058']->rejected_qty);

        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                $this->assertSame($line->quantity, $line->accepted + $line->rejected + $line->outstanding + $line->cancelled, "{$order->number}: quantities do not add up.");
            }
        }

        $this->assertSame('PO-0063', $this->purchasing()->nextOrderNumber());
        $this->assertSame('DR-0032', $this->purchasing()->nextDeliveryNumber());
    }

    public function test_supplier_returns(): void
    {
        $returns = app(SupplierReturnService::class);

        $this->assertSame(SupplierReturnStatus::Replaced, $returns->find(3)->status);
        $this->assertSame(SupplierReturnStatus::AwaitingReplacement, $returns->find(4)->status);
        $this->assertSame('SRN-0005', $returns->nextNumber());

        $line = $returns->returnableLines($this->purchasing()->findDelivery(29))->firstWhere('product_id', 4);
        // 8 accepted, 1 already returned, but only 3 are still in stock.
        $this->assertSame(1, $line->returned);
        $this->assertSame(3, $line->returnable);
    }

    public function test_supplier_costs_come_from_deliveries_and_quotes(): void
    {
        $suppliers = app(SupplierCostService::class);
        $offers = $suppliers->offers();
        $productIds = app(ProductService::class)->list()->pluck('id');

        foreach ($offers as $offer) {
            $this->assertContains($offer['product_id'], $productIds, 'Suppliers must sell Inventory products.');
            $this->assertTrue($offer['last_purchased'] !== null || $offer['quoted_on'] !== null);
        }

        // Every supplier/product delivered appears at the cost and date of its latest delivery, unless quoted since.
        foreach ($this->purchasing()->deliveries()->reverse() as $d) {
            foreach ($d->lines as $line) {
                $offer = $offers->first(fn ($o) => $o['supplier_id'] === $d->supplier_id && $o['product_id'] === $line->product_id);
                $this->assertNotNull($offer);
                $this->assertGreaterThanOrEqual(substr($d->date, 0, 10), $offer['last_purchased']);
            }
        }
        $bayviewOil = $offers->first(fn ($o) => $o['supplier_id'] === 2 && $o['product_id'] === 3);
        $this->assertEquals(180, $bayviewOil['cost']);
        $this->assertSame('2026-12-06', $bayviewOil['last_purchased']);

        // An open order is priced at that supplier's cost.
        foreach ($this->purchasing()->findOrder(62)->lines as $line) {
            $this->assertEquals($suppliers->costsBySupplier()[2][$line->product_id], $line->unit_cost);
        }

        // The supplier page's last purchase matches its purchase history.
        $history = $this->purchasing()->supplierHistory(3)->whereNotNull('delivery_id');
        $this->assertSame(substr($history->first()->date, 0, 10), $suppliers->supplierProducts(3)->max('last_purchased'));
    }

    public function test_supplier_purchase_history_comes_from_purchasing(): void
    {
        $history = $this->get('/suppliers/2')->assertOk()->viewData('supplier')->purchases;

        $this->assertEquals($this->purchasing()->supplierHistory(2), $history);
        $this->assertSame(['PO-0062', 'PO-0061'], $history->take(2)->pluck('po_ref')->all());
    }

    public function test_suppliers_does_not_depend_on_purchasing(): void
    {
        // Purchasing reads Suppliers; the reverse goes through SupplierCostService, the controllers,
        // or the stored records (PurchaseRecords, which has no dependencies).
        $source = file_get_contents(app_path('Services/Suppliers/SupplierService.php'));

        $this->assertStringNotContainsString('App\Services\Purchasing\PurchaseService', $source);
        $this->assertStringNotContainsString('PurchaseService::class', $source);
        $this->assertNull((new \ReflectionClass(PurchaseRecords::class))->getConstructor());
    }

    public function test_everyone_named_in_purchasing_has_a_user_account(): void
    {
        $names = app(UserService::class)->users()->pluck('name');

        $this->purchasing()->orders()->pluck('ordered_by')
            ->merge($this->purchasing()->deliveries()->pluck('received_by'))
            ->merge(app(SupplierReturnService::class)->list()->pluck('returned_by'))
            ->unique()
            ->each(fn ($name) => $this->assertContains($name, $names, "$name is named in Purchasing but has no user account."));
    }

    public function test_product_page_shows_supplier_costs(): void
    {
        $this->withoutVite()->get('/inventory/products/1')
            ->assertOk()
            ->assertSeeInOrder(['Supplier costs', 'Northstar Lubricants Trading', '₱232.00', 'Southpoint Motorworks Supply', '₱228.00', 'Price history'])
            ->assertDontSee('vs lowest');
    }
}
