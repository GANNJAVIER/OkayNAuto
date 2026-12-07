<?php

namespace Tests\Feature;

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

    /**
     * Placeholder screens of the other modules, linked from the sidebar and dashboard.
     *
     * @return array<string, array{0: string}>
     */
    public static function placeholderPages(): array
    {
        $uris = [
            '/inventory/products', '/inventory/products/3', '/inventory/categories', '/inventory/stock-movements', '/inventory/stock-counts',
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
