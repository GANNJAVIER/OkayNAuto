<?php

namespace Tests\Feature;

use App\Services\Inventory\CategoryService;
use App\Services\Inventory\ProductService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Frontend-first smoke test: the screens render without a database.
 */
class PageRenderTest extends TestCase
{
    public function test_login_page_renders(): void
    {
        $this->withoutVite()->get('/login')
            ->assertOk()
            ->assertSee('Sign in');
    }

    public function test_login_requires_username_and_password(): void
    {
        $this->post('/login')->assertSessionHasErrors(['username', 'password']);
    }

    public function test_login_stub_goes_to_dashboard(): void
    {
        $this->post('/login', ['username' => 'owner', 'password' => 'anything'])
            ->assertRedirect(route('dashboard'));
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
                "Today's sales", '₱6,590.00', '6 transactions',
                'Sales, last 7 days', 'Receivables aging',
                'Best-selling products', 'Low-stock items',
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
        $this->withoutVite()->get('/inventory/products/3')
            ->assertOk()
            ->assertSeeInOrder(['Oil Filter', 'FLT-OIL-01', 'On hand', 'Low stock', 'Recent stock movements', 'SR-0147', 'DR-0031']);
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

    public function test_product_update_answers_pending(): void
    {
        $this->put('/inventory/products/3', ['cost' => 200, 'markup' => 15])
            ->assertRedirect(route('inventory.products.show', 3))
            ->assertSessionHas('info');
    }

    public function test_unknown_product_is_404(): void
    {
        $this->withoutVite()->get('/inventory/products/999')->assertNotFound();
    }

    public function test_categories_list_renders_every_category(): void
    {
        $response = $this->withoutVite()->get('/inventory/categories')
            ->assertOk()
            ->assertSeeInOrder(['Categories', 'In use', 'Empty', 'Need restocking'])
            ->assertSee('Add category');

        foreach (CategoryService::NAMES as $name) {
            $response->assertSee($name);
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
            ->assertSeeInOrder(['Stock in', 'Stock out', 'Adjustments', 'SR-0148', 'DR-0029'])
            ->assertSee('Record stock movement');

        $this->withoutVite()->get('/inventory/stock-movements?type=adjustment')
            ->assertOk()
            ->assertSee('ADJ-0009')
            ->assertDontSee('DR-0031');

        $this->withoutVite()->get('/inventory/stock-movements?from=2026-12-06&to=2026-12-06')
            ->assertOk()
            ->assertSee('DR-0031')
            ->assertDontSee('SR-0148');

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

    public function test_inventory_forms_answer_pending(): void
    {
        $this->post('/inventory/categories', ['name' => 'Clutch Kits'])
            ->assertRedirect(route('inventory.categories.index'))->assertSessionHas('info');
        $this->post('/inventory/stock-movements', ['product_id' => 3, 'type' => 'adjustment', 'quantity' => -1])
            ->assertRedirect(route('inventory.movements.index'))->assertSessionHas('info');
        $this->post('/inventory/stock-counts', ['counted' => [3 => 4]])
            ->assertRedirect(route('inventory.counts.index'))->assertSessionHas('info');
    }

    /**
     * Placeholder screens of the other modules, linked from the sidebar and dashboard.
     *
     * @return array<string, array{0: string}>
     */
    public static function placeholderPages(): array
    {
        $uris = [
            '/purchasing/purchase-orders', '/purchasing/purchase-orders/create', '/purchasing/deliveries', '/purchasing/supplier-returns',
            '/suppliers', '/suppliers/payables',
            '/sales', '/sales/create', '/sales/returns', '/sales/148',
            '/billing/customers', '/billing/statements', '/billing/payments',
            '/reports', '/reports/sales',
            '/admin/users', '/admin/roles', '/admin/audit-logs', '/admin/backups', '/admin/settings',
        ];

        return array_combine($uris, array_map(fn ($uri) => [$uri], $uris));
    }

    #[DataProvider('placeholderPages')]
    public function test_placeholder_page_renders(string $uri): void
    {
        $file = 'routes/modules/'.strtok(ltrim($uri, '/'), '/').'.php';

        $this->assertFileExists(base_path($file));
        $this->withoutVite()->get($uri)
            ->assertOk()
            ->assertSee('This screen is not built yet')
            ->assertSee($file);
    }
}
