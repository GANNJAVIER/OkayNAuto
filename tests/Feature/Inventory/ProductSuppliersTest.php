<?php

namespace Tests\Feature\Inventory;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Client request (Dec 2026): the product form lists the product's suppliers,
 * picked from a dropdown of the existing suppliers. Each one then lists the
 * product on its page, with no cost (the owner compares the suppliers' costs
 * on the product page and orders from the cheapest).
 */
class ProductSuppliersTest extends TestCase
{
    private const PRODUCT = [
        'name' => 'Brake Fluid DOT4', 'sku' => 'BRK-FLD-D4', 'category' => 'Brake Pads', 'brand' => 'Prestone',
        'unit' => 'bottle', 'cost' => 150, 'markup' => 25, 'stock' => 0, 'low_stock_level' => 4,
    ];

    private function productId(): int
    {
        return (int) DB::table('products')->where('sku', 'BRK-FLD-D4')->value('id');
    }

    public function test_the_form_offers_a_dropdown_of_the_active_suppliers(): void
    {
        $this->withoutVite();
        $html = $this->get('/inventory/products/create')->assertOk()->assertSee('Suppliers')->assertSee('Add supplier')->getContent();

        preg_match('/<select name="suppliers\[\]".*?<\/select>/s', $html, $select);
        $this->assertStringContainsString('Northstar Lubricants Trading', $select[0]);
        $this->assertStringNotContainsString('Rizal Hardware', $select[0], 'An inactive supplier is not offered.');
    }

    public function test_a_new_product_is_listed_on_each_suppliers_page_without_a_cost(): void
    {
        $this->post('/inventory/products', self::PRODUCT + ['suppliers' => ['1', '', '8']])->assertSessionHasNoErrors();
        $id = $this->productId();

        $this->assertSame([1, 8], DB::table('supplier_products')->where('product_id', $id)->whereNull('removed_at')
            ->orderBy('supplier_id')->pluck('supplier_id')->map(fn ($s) => (int) $s)->all());
        $this->assertSame(0, DB::table('supplier_products')->where('product_id', $id)->whereNotNull('quoted_cost')->count());

        $this->withoutVite();
        foreach ([1, 8] as $supplier) {
            $this->get("/suppliers/$supplier")->assertOk()->assertSee('Brake Fluid DOT4')->assertSee('Not yet');
        }
        $this->get("/inventory/products/$id")->assertSee('Northstar Lubricants Trading')->assertSee('No delivery yet');
        $this->get("/inventory/products/$id/edit")->assertOk()->assertSee('<option value="8" selected>', false);

        // A purchase order from Northstar can now include it, at the product's own cost.
        $this->get('/purchasing/purchase-orders/create?supplier=1')->assertOk()->assertSee('BRK-FLD-D4');
    }

    public function test_editing_adds_and_removes_suppliers(): void
    {
        $this->post('/inventory/products', self::PRODUCT + ['suppliers' => [1, 8]])->assertSessionHasNoErrors();
        $id = $this->productId();

        $this->put("/inventory/products/$id", self::PRODUCT + ['suppliers' => [8, 3]])->assertSessionHasNoErrors();
        $listed = fn () => DB::table('supplier_products')->where('product_id', $id)->whereNull('removed_at')
            ->orderBy('supplier_id')->pluck('supplier_id')->map(fn ($s) => (int) $s)->all();
        $this->assertSame([3, 8], $listed());
        $this->withoutVite();
        preg_match('/id="pane-products".*?<\/table>/s', $this->get('/suppliers/1')->getContent(), $tab);
        $this->assertStringNotContainsString('Brake Fluid DOT4', $tab[0], 'Taken off Northstar\'s products.');

        // Clearing every row takes it off every supplier.
        $this->put("/inventory/products/$id", self::PRODUCT + ['suppliers' => ['']])->assertSessionHasNoErrors();
        $this->assertSame([], $listed());
    }

    public function test_bad_supplier_choices_are_refused_and_nothing_is_saved(): void
    {
        $this->post('/inventory/products', self::PRODUCT + ['suppliers' => [1, 1]])->assertSessionHasErrors('suppliers.1');
        $this->post('/inventory/products', self::PRODUCT + ['suppliers' => [5]])->assertSessionHasErrors(['suppliers.0' => 'Choose an active supplier from the list.']);
        $this->post('/inventory/products', self::PRODUCT + ['suppliers' => [999]])->assertSessionHasErrors('suppliers.0');
        $this->assertDatabaseMissing('products', ['sku' => 'BRK-FLD-D4']);
    }
}
