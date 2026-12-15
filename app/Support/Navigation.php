<?php

namespace App\Support;

use App\Services\Reports\ReportService;
use Illuminate\Support\Facades\Gate;

/**
 * Single source of truth for the sidebar menu.
 *
 * Each module has a label, a Bootstrap Icons name, a tint (the colour of its
 * icon tile, .ona-tile--<tint> in components/_tiles.scss),
 * and either a route (single link) or a list of child links. Who sees a link
 * is the permission on its route (visible()), never a list here.
 * A child may also name a "can" permission it needs besides its route's.
 * "active" is a route-name pattern passed to request()->routeIs(). A child
 * may add "params" for its route (the Reports categories): it is then active
 * only when the current URL has those route parameters too.
 */
class Navigation
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function modules(): array
    {
        return [
            [
                'label' => 'Dashboard',
                'icon' => 'speedometer2',
                'tint' => 'blue',
                'route' => 'dashboard',
                'active' => 'dashboard',
            ],
            [
                'label' => 'Inventory',
                'icon' => 'box-seam',
                'tint' => 'orange',
                'active' => 'inventory.*',
                'children' => [
                    ['label' => 'Products', 'route' => 'inventory.products.index', 'active' => 'inventory.products.*'],
                    ['label' => 'Categories', 'route' => 'inventory.categories.index', 'active' => 'inventory.categories.*'],
                    // Physical counts live under Stock Movements (a tab there), client decision Dec 2026.
                    ['label' => 'Stock Movements', 'route' => 'inventory.movements.index', 'active' => ['inventory.movements.*', 'inventory.counts.*']],
                ],
            ],
            [
                'label' => 'Purchasing',
                'icon' => 'cart-plus',
                'tint' => 'teal',
                'active' => 'purchasing.*',
                'children' => [
                    ['label' => 'Purchase Orders', 'route' => 'purchasing.orders.index', 'active' => 'purchasing.orders.*'],
                    ['label' => 'Deliveries', 'route' => 'purchasing.deliveries.index', 'active' => 'purchasing.deliveries.*'],
                    ['label' => 'Supplier Returns', 'route' => 'purchasing.returns.index', 'active' => 'purchasing.returns.*'],
                ],
            ],
            [
                'label' => 'Suppliers',
                'icon' => 'truck',
                'tint' => 'green',
                'active' => 'suppliers.*',
                'children' => [
                    ['label' => 'Supplier List', 'route' => 'suppliers.index', 'active' => ['suppliers.index', 'suppliers.create', 'suppliers.show', 'suppliers.edit']],
                    ['label' => 'Accounts Payable', 'route' => 'suppliers.payables.index', 'active' => 'suppliers.payables.*'],
                ],
            ],
            [
                'label' => 'Sales',
                'icon' => 'receipt',
                'tint' => 'indigo',
                'active' => 'sales.*',
                'children' => [
                    ['label' => 'New Sale', 'route' => 'sales.create', 'active' => 'sales.create'],
                    ['label' => 'Sales History', 'route' => 'sales.index', 'active' => ['sales.index', 'sales.show']],
                    ['label' => 'Returns & Exchanges', 'route' => 'sales.returns.index', 'active' => 'sales.returns.*'],
                ],
            ],
            [
                'label' => 'Customers & Billing',
                'icon' => 'people',
                'tint' => 'pink',
                'active' => 'billing.*',
                'children' => [
                    ['label' => 'Customers', 'route' => 'billing.customers.index', 'active' => 'billing.customers.*'],
                    ['label' => 'Statements of Account', 'route' => 'billing.statements.index', 'active' => 'billing.statements.*'],
                    ['label' => 'Customer Payments', 'route' => 'billing.payments.index', 'active' => 'billing.payments.*'],
                ],
            ],
            [
                'label' => 'Reports',
                'icon' => 'bar-chart-line',
                'tint' => 'purple',
                'active' => 'reports.*',
                'children' => [
                    ['label' => 'Overview', 'route' => 'reports.index', 'active' => 'reports.index'],
                    ...array_map(
                        fn (string $key, array $category) => ['label' => $category['title'], 'route' => 'reports.show',
                            'params' => ['category' => $key], 'active' => ['reports.show', 'reports.export']]
                            + (in_array($key, ReportService::CUSTOMER_CATEGORIES, true) ? ['can' => 'billing_view'] : []),
                        array_keys(ReportService::CATEGORIES),
                        ReportService::CATEGORIES,
                    ),
                ],
            ],
            [
                'label' => 'Administration',
                'icon' => 'shield-lock',
                'tint' => 'gray',
                'active' => 'admin.*',
                'children' => [
                    ['label' => 'Users', 'route' => 'admin.users.index', 'active' => 'admin.users.*'],
                    ['label' => 'Roles & Permissions', 'route' => 'admin.roles.index', 'active' => 'admin.roles.*'],
                    ['label' => 'Audit Trail', 'route' => 'admin.audit-logs.index', 'active' => 'admin.audit-logs.*'],
                    ['label' => 'Backup & Restore', 'route' => 'admin.backups.index', 'active' => 'admin.backups.*'],
                    ['label' => 'Settings', 'route' => 'admin.settings.index', 'active' => 'admin.settings.*'],
                ],
            ],
        ];
    }

    /**
     * The menu for the signed-in account: each link only if its route's
     * permission allows it (App\Support\Access), and each module only if it
     * still has a link.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function visible(): array
    {
        $menu = [];
        foreach (self::modules() as $module) {
            if (isset($module['children'])) {
                $module['children'] = array_values(array_filter($module['children'], fn (array $child) => Access::route($child['route'])
                    && (! isset($child['can']) || Gate::allows($child['can']))));
                if ($module['children'] === []) {
                    continue;
                }
            } elseif (! Access::route($module['route'])) {
                continue;
            }
            $menu[] = $module;
        }

        return $menu;
    }
}
