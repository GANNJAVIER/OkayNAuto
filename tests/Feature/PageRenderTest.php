<?php

namespace Tests\Feature;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Frontend-first smoke test: every screen renders without a database.
 */
class PageRenderTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function pages(): array
    {
        $uris = [
            '/login', '/dashboard',
            '/inventory/products', '/inventory/products/create', '/inventory/products/1', '/inventory/products/1/edit',
            '/inventory/categories', '/inventory/stock-movements', '/inventory/stock-counts', '/inventory/stock-counts/create',
            '/purchasing/purchase-orders', '/purchasing/purchase-orders/create', '/purchasing/purchase-orders/31',
            '/purchasing/deliveries', '/purchasing/deliveries/create', '/purchasing/supplier-returns',
            '/suppliers', '/suppliers/create', '/suppliers/1', '/suppliers/1/edit', '/suppliers/payables',
            '/sales', '/sales/create', '/sales/142', '/sales/returns',
            '/billing/customers', '/billing/customers/create', '/billing/customers/1', '/billing/customers/1/edit',
            '/billing/statements', '/billing/statements/12', '/billing/payments',
            '/reports', '/reports/inventory', '/reports/sales',
            '/admin/users', '/admin/users/create', '/admin/roles', '/admin/audit-logs', '/admin/backups', '/admin/settings',
        ];

        return array_combine($uris, array_map(fn ($uri) => [$uri], $uris));
    }

    #[DataProvider('pages')]
    public function test_page_renders(string $uri): void
    {
        $this->withoutVite()->get($uri)->assertOk();
    }

    public function test_root_redirects_to_dashboard(): void
    {
        $this->get('/')->assertRedirect('/dashboard');
    }

    public function test_unknown_record_returns_not_found(): void
    {
        $this->withoutVite()->get('/inventory/products/999')->assertNotFound();
    }

    public function test_write_actions_redirect_with_pending_notice(): void
    {
        $this->post('/inventory/products')
            ->assertRedirect(route('inventory.products.index'))
            ->assertSessionHas('info');
    }
}
