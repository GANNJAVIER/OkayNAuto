<?php

use App\Enums\AuditEvent;
use App\Enums\PermissionLevel;
use App\Enums\Role;
use App\Services\Admin\AuditLogService;
use App\Services\Admin\RoleService;
use App\Support\Procedure;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Client decision (Dec 2026) for the inventory role:
 * - no customers and billing (customer payments, SOAs, corrections, refunds);
 * - no adding categories (new owner-only permission inventory_categories);
 * - no adding or editing suppliers (new owner-only permission suppliers_manage).
 * RoleService::catalog() has the new defaults; this moves the levels already
 * saved in role_permissions to them, in the owner's name, with an audit entry.
 * A fresh database has no rows yet here (RolePermissionSeeder uses the new
 * defaults), so nothing happens there.
 */
return new class extends Migration
{
    private const CHANGES = [
        'inventory_billing' => [
            'billing_payments' => 'none', 'billing_payment_correct' => 'none',
            'inventory_categories' => 'none', 'suppliers_manage' => 'none',
        ],
        'cashier' => ['inventory_categories' => 'none', 'suppliers_manage' => 'none'],
    ];

    public function up(): void
    {
        $owner = DB::table('users')->where('role', 'owner')->where('status', 'active')->orderBy('id')->value('id');
        if ($owner === null || ! DB::table('role_permissions')->exists()) {
            return;
        }
        $catalog = RoleService::catalog();

        DB::transaction(function () use ($owner, $catalog) {
            foreach (self::CHANGES as $role => $levels) {
                $changes = [];
                foreach ($levels as $permission => $level) {
                    $old = DB::table('role_permissions')->where(compact('role', 'permission'))->value('level');
                    if ($old === $level) {
                        continue;
                    }
                    Procedure::call('role_permission_save', ['actor' => $owner, 'role' => $role, 'permission' => $permission, 'level' => $level]);
                    // A new permission (no row before) is only recorded, not reported as a change.
                    if ($old !== null) {
                        $changes[] = ['field' => $catalog[$permission]['action'],
                            'old' => PermissionLevel::tryFrom((string) $old)?->label(), 'new' => PermissionLevel::from($level)->label()];
                    }
                }
                if ($changes) {
                    app(AuditLogService::class)->record('Roles', AuditEvent::Updated, 'Changed role permissions',
                        Role::from($role)->label(), changes: $changes,
                        reason: 'The inventory role has no access to customers and billing (client decision).', userId: $owner);
                }
            }
        });
    }

    public function down(): void
    {
        // Levels are data the owner edits in Roles & Permissions; nothing to undo here.
    }
};
