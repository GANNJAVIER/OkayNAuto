<?php

namespace App\Services\Admin;

use App\Enums\AuditEvent;
use App\Enums\PermissionLevel;
use App\Enums\Role;
use App\Enums\UserStatus;
use App\Support\Procedure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * System Administration > Roles & Permissions.
 *
 * The three roles are fixed (App\Enums\Role); the owner can change what the
 * Cashier and Inventory/Billing roles may do. The Owner role always has every
 * permission, and "locked" permissions are owner-only by client requirement.
 *
 * The permissions themselves (name, area, owner-only, default level) are
 * catalog() below; each editable role's level is a row of role_permissions.
 */
class RoleService
{
    /** The roles the owner can edit; the Owner role always has full access. */
    public const EDITABLE_ROLES = ['cashier', 'inventory_billing'];

    /** @var array<string, array<string, string>> role => permission => level, read once per request */
    private array $levels = [];

    public function __construct(private UserService $users, private AuditLogService $audit) {}

    /**
     * Every permission: key => area, action, locked (owner-only), and the default
     * level for each role.
     *
     * @return array<string, array{area: string, action: string, locked: bool, defaults: array<string, PermissionLevel>}>
     */
    public static function catalog(): array
    {
        [$yes, $approval, $no] = [PermissionLevel::Allowed, PermissionLevel::Approval, PermissionLevel::None];

        // [key, area, action, locked, cashier default, inventory/billing default]
        $rows = [
            ['sales_record', 'Sales', 'Record sales and print receipts', false, $yes, $no],
            ['sales_discount', 'Sales', 'Give discounts', false, $approval, $no],
            // Returns within the return period (Settings) need no approval; a later
            // return always needs the owner's (ReturnService::create()).
            ['sales_returns', 'Sales', 'Process returns and exchanges', false, $yes, $no],
            ['sales_void', 'Sales', 'Cancel a completed sale', false, $approval, $no],
            ['inventory_view', 'Inventory', 'View products, selling prices and stock', false, $yes, $yes],
            ['inventory_costs', 'Inventory', 'View costs and profit', true, $no, $no],
            ['inventory_stock', 'Inventory', 'Record deliveries, supplier returns, stock counts and adjustments', false, $no, $yes],
            // Client decision (Dec 2026): only the owner adds categories (products are owner-only through inventory_costs).
            ['inventory_categories', 'Inventory', 'Add categories', true, $no, $no],
            // Who may create purchase orders is still open with the client: owner-only
            // until they decide, then the owner changes this one level.
            ['purchasing_orders', 'Purchasing & Suppliers', 'Create and cancel purchase orders', false, $no, $no],
            ['purchasing_manage', 'Purchasing & Suppliers', 'View suppliers, pay supplier invoices', false, $no, $yes],
            // Client decision (Dec 2026): only the owner adds or edits suppliers and what they sell.
            ['suppliers_manage', 'Purchasing & Suppliers', 'Add and edit suppliers and the products they sell', true, $no, $no],
            ['billing_payments', 'Billing', 'Record customer payments, prepare SOAs', false, $no, $no],
            // Payment corrections need no approval (client decision, Dec 2026): the cashier
            // corrects customer payments; supplier payments are corrected under
            // purchasing_manage. Only sale cancellations (and discounts) wait for the owner.
            // The inventory role has no access to customers and billing (Dec 2026).
            ['billing_payment_correct', 'Billing', 'Correct or void a customer payment, refund an advance', false, $yes, $no],
            // BR-14: only the owner may correct an issued Statement of Account.
            ['billing_correct', 'Billing', 'Correct an issued SOA', true, $no, $no],
            ['billing_credit_hold', 'Billing', 'Allow credit sales for customers on hold', true, $no, $no],
            ['reports_view', 'Reports', 'Sales, inventory and billing reports', false, $no, $yes],
            ['reports_profit', 'Reports', 'Profit reports', true, $no, $no],
            ['admin_manage', 'Administration', 'Users, roles, audit trail, backups and settings', true, $no, $no],
        ];

        $catalog = [];
        foreach ($rows as [$key, $area, $action, $locked, $cashier, $inventory]) {
            $catalog[$key] = [
                'area' => $area, 'action' => $action, 'locked' => $locked,
                'defaults' => ['owner' => $yes, 'cashier' => $cashier, 'inventory_billing' => $inventory],
            ];
        }

        return $catalog;
    }

    /**
     * Every permission with each role's level and default, in catalog order.
     */
    public function permissions(): Collection
    {
        $levels = DB::table('role_permissions')->get()
            ->groupBy('role')->map(fn ($rows) => $rows->pluck('level', 'permission'));

        return collect(self::catalog())->map(function (array $permission, string $key) use ($levels) {
            $level = fn (string $role) => PermissionLevel::tryFrom($levels[$role][$key] ?? '') ?? $permission['defaults'][$role];

            return (object) [
                'key' => $key,
                'area' => $permission['area'],
                'action' => $permission['action'],
                'locked' => $permission['locked'],
                'levels' => (object) ['owner' => PermissionLevel::Allowed, 'cashier' => $level('cashier'), 'inventory_billing' => $level('inventory_billing')],
                'defaults' => (object) $permission['defaults'],
            ];
        })->values();
    }

    /**
     * What a role may do for one permission. The owner may do everything; an
     * owner-only (locked) permission is never more than "No access" for others.
     */
    public function level(Role $role, string $permission): PermissionLevel
    {
        if ($role === Role::Owner) {
            return PermissionLevel::Allowed;
        }
        $catalog = self::catalog()[$permission] ?? null;
        if (! $catalog || $catalog['locked']) {
            return PermissionLevel::None;
        }

        // One query per role per request: the menu and every button ask.
        $this->levels[$role->value] ??= DB::table('role_permissions')->where('role', $role->value)->pluck('level', 'permission')->all();

        return PermissionLevel::tryFrom((string) ($this->levels[$role->value][$permission] ?? '')) ?? $catalog['defaults'][$role->value];
    }

    /**
     * The roles with their users and permission counts.
     */
    public function roles(): Collection
    {
        $permissions = $this->permissions();
        $users = $this->users->users();
        $updated = DB::table('role_permissions')
            ->leftJoin('users', 'users.id', '=', 'role_permissions.updated_by')
            ->orderByDesc('role_permissions.updated_at')
            ->get(['role_permissions.role', 'role_permissions.updated_at', 'users.name'])
            ->unique('role')->keyBy('role');

        return collect(Role::cases())->map(function (Role $role) use ($permissions, $users, $updated) {
            $levels = $permissions->map(fn ($permission) => $permission->levels->{$role->value});
            $members = $users->where('role', $role);

            return (object) [
                'role' => $role,
                'editable' => $role !== Role::Owner,
                'users' => $members->where('status', '!=', UserStatus::Inactive)->values()->all(),
                'inactive_users' => $members->where('status', UserStatus::Inactive)->count(),
                'allowed' => $levels->filter(fn ($level) => $level === PermissionLevel::Allowed)->count(),
                'approval' => $levels->filter(fn ($level) => $level === PermissionLevel::Approval)->count(),
                'changed' => $permissions->filter(fn ($p) => $p->levels->{$role->value} !== $p->defaults->{$role->value})->count(),
                'updated_at' => UserService::time($updated[$role->value]->updated_at ?? null),
                'updated_by' => $updated[$role->value]->name ?? null,
            ];
        });
    }

    public function role(Role $role): object
    {
        return $this->roles()->first(fn ($row) => $row->role === $role);
    }

    /**
     * Saves an editable role's levels and records each change.
     *
     * @param  array<string, string>  $levels  permission key => PermissionLevel value
     */
    public function save(Role $role, array $levels, string $action = 'Changed role permissions'): void
    {
        DB::transaction(function () use ($role, $levels, $action) {
            $current = $this->permissions()->keyBy('key');
            $changes = [];

            foreach (self::catalog() as $key => $permission) {
                $new = PermissionLevel::from($levels[$key]);
                $old = $current[$key]->levels->{$role->value};
                if ($new === $old) {
                    continue;
                }
                Procedure::call('role_permission_save', ['actor' => auth()->id(), 'role' => $role, 'permission' => $key, 'level' => $new]);
                $changes[] = ['field' => $permission['action'], 'old' => $old->label(), 'new' => $new->label()];
            }

            if ($changes) {
                $this->audit->record('Roles', AuditEvent::Updated, $action, $role->label(), changes: $changes);
            }
        });

        unset($this->levels[$role->value]);
    }

    public function reset(Role $role): void
    {
        $this->save($role, collect(self::catalog())->map(fn ($p) => $p['defaults'][$role->value]->value)->all(), 'Reset role permissions to defaults');
    }
}
