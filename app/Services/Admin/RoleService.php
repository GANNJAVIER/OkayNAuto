<?php

namespace App\Services\Admin;

use App\Enums\PermissionLevel;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * System Administration > Roles & Permissions.
 *
 * The three roles are fixed (App\Enums\Role); the owner can change what the
 * Cashier and Inventory/Billing roles may do. The Owner role always has every
 * permission, and "locked" permissions are owner-only by client requirement.
 *
 * Frontend-first: sample data shaped like future Eloquent results
 * (a role_permissions table: role, permission key, level).
 */
class RoleService
{
    public function __construct(private UserService $users) {}

    /**
     * Every permission with each role's level, grouped later by "area".
     */
    public function permissions(): Collection
    {
        return SampleData::collect(array_map(fn (array $row) => [
            'key' => $row[0],
            'area' => $row[1],
            'action' => $row[2],
            'locked' => $row[3],
            'levels' => ['owner' => PermissionLevel::Allowed, 'cashier' => $row[4], 'inventory_billing' => $row[5]],
            'defaults' => ['owner' => PermissionLevel::Allowed, 'cashier' => $row[6] ?? $row[4], 'inventory_billing' => $row[7] ?? $row[5]],
        ], $this->permissionRows()));
    }

    /**
     * The roles with their users and permission counts.
     */
    public function roles(): Collection
    {
        $permissions = $this->permissions();
        $users = $this->users->users();

        return collect(Role::cases())->map(function (Role $role) use ($permissions, $users) {
            $levels = $permissions->map(fn ($permission) => $permission->levels->{$role->value});
            $members = $users->where('role', $role);

            return SampleData::object([
                'role' => $role,
                'editable' => $role !== Role::Owner,
                'users' => $members->where('status', '!=', UserStatus::Inactive)->values()->all(),
                'inactive_users' => $members->where('status', UserStatus::Inactive)->count(),
                'allowed' => $levels->filter(fn ($level) => $level === PermissionLevel::Allowed)->count(),
                'approval' => $levels->filter(fn ($level) => $level === PermissionLevel::Approval)->count(),
                'changed' => $permissions->filter(fn ($p) => $p->levels->{$role->value} !== $p->defaults->{$role->value})->count(),
                'updated_at' => $this->updatedRows()[$role->value][0] ?? null,
                'updated_by' => $this->updatedRows()[$role->value][1] ?? null,
            ]);
        });
    }

    public function role(Role $role): object
    {
        return $this->roles()->first(fn ($row) => $row->role === $role);
    }

    /**
     * When each editable role's permissions last changed.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    private function updatedRows(): array
    {
        return [
            'cashier' => ['2026-11-20 17:15', 'Store Owner'],
            'inventory_billing' => ['2026-09-01 08:30', 'Store Owner'],
        ];
    }

    /**
     * [key, area, action, locked, cashier, inventory/billing, default cashier, default inventory/billing]
     * Defaults are only given where the current level differs from the default.
     *
     * @return array<int, array<int, mixed>>
     */
    private function permissionRows(): array
    {
        [$yes, $approval, $no] = [PermissionLevel::Allowed, PermissionLevel::Approval, PermissionLevel::None];

        return [
            ['sales_record', 'Sales', 'Record sales and print receipts', false, $yes, $no],
            ['sales_discount', 'Sales', 'Give discounts', false, $approval, $no],
            ['sales_returns', 'Sales', 'Process returns and exchanges', false, $yes, $no, $approval],
            ['sales_void', 'Sales', 'Cancel a completed sale', false, $approval, $no],
            ['inventory_view', 'Inventory', 'View products, selling prices and stock', false, $yes, $yes],
            ['inventory_costs', 'Inventory', 'View costs and profit', true, $no, $no],
            ['inventory_stock', 'Inventory', 'Record deliveries, stock counts and adjustments', false, $no, $yes],
            ['purchasing_manage', 'Purchasing & Suppliers', 'Purchase orders and supplier payments', false, $no, $yes],
            ['billing_payments', 'Billing', 'Record customer payments, prepare SOAs', false, $no, $yes],
            // Payment corrections: owner or senior staff (client interview); the owner
            // decides who counts as senior by setting this level.
            ['billing_payment_correct', 'Billing', 'Correct or void a customer payment, refund an advance', false, $no, $approval],
            // BR-14: only the owner may correct an issued Statement of Account.
            ['billing_correct', 'Billing', 'Correct an issued SOA', true, $no, $no],
            ['billing_credit_hold', 'Billing', 'Allow credit sales for customers on hold', true, $no, $no],
            ['reports_view', 'Reports', 'Sales, inventory and billing reports', false, $no, $yes],
            ['reports_profit', 'Reports', 'Profit reports', true, $no, $no],
            ['admin_manage', 'Administration', 'Users, roles, audit trail, backups and settings', true, $no, $no],
        ];
    }
}
