<?php

use App\Enums\AuditEvent;
use App\Enums\PermissionLevel;
use App\Enums\Role;
use App\Services\Admin\AuditLogService;
use App\Support\Procedure;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Client decision (Dec 2026): only sale cancellations (and discounts) wait for
 * the owner. Customer payment corrections need no approval for the cashier or
 * the inventory/billing staff, and the cashier processes returns within the
 * return period without approval (a later return still needs the owner's).
 * RoleService::catalog() has the new defaults; this moves the levels already
 * saved in role_permissions to them, in the owner's name, with an audit entry.
 *
 * A fresh database has no rows yet here (RolePermissionSeeder uses the new
 * defaults), so nothing happens there.
 */
return new class extends Migration
{
    private const CHANGES = [
        'cashier' => ['billing_payment_correct' => 'allowed', 'sales_returns' => 'allowed'],
        'inventory_billing' => ['billing_payment_correct' => 'allowed'],
    ];


    public function up(): void
    {
        $owner = DB::table('users')->where('role', 'owner')->where('status', 'active')->orderBy('id')->value('id');
        if ($owner === null || ! DB::table('role_permissions')->exists()) {
            return;
        }

        DB::transaction(function () use ($owner) {
            foreach (self::CHANGES as $role => $levels) {
                $changes = [];
                foreach ($levels as $permission => $level) {
                    $old = DB::table('role_permissions')->where(compact('role', 'permission'))->value('level');
                    if ($old === $level) {
                        continue;
                    }
                    Procedure::call('role_permission_save', ['actor' => $owner, 'role' => $role, 'permission' => $permission, 'level' => $level]);
                    $changes[] = ['field' => $permission === 'sales_returns' ? 'Process returns and exchanges' : 'Correct or void a customer payment, refund an advance',
                        'old' => PermissionLevel::tryFrom((string) $old)?->label(), 'new' => PermissionLevel::from($level)->label()];
                }
                if ($changes) {
                    app(AuditLogService::class)->record('Roles', AuditEvent::Updated, 'Changed role permissions',
                        Role::from($role)->label(), changes: $changes,
                        reason: 'Only sale cancellations need the owner\'s approval (client decision).', userId: $owner);
                }
            }
        });
    }

    public function down(): void
    {
        // Levels are data the owner edits in Roles & Permissions; nothing to undo here.
    }
};
