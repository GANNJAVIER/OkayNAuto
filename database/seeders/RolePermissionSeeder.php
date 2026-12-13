<?php

namespace Database\Seeders;

use App\Enums\PermissionLevel;
use App\Services\Admin\RoleService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Each editable role starts at the default levels in RoleService::catalog(),
 * except that in the sample the owner let cashiers process returns without
 * approval (changed Nov 20, 2026).
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $changed = ['cashier' => ['sales_returns' => PermissionLevel::Allowed]];
        $updated = ['cashier' => '2026-11-20 17:15', 'inventory_billing' => '2026-09-01 08:30'];

        foreach (RoleService::EDITABLE_ROLES as $role) {
            foreach (RoleService::catalog() as $key => $permission) {
                DB::table('role_permissions')->insert([
                    'role' => $role,
                    'permission' => $key,
                    'level' => ($changed[$role][$key] ?? $permission['defaults'][$role])->value,
                    'updated_by' => 1,
                    'updated_at' => $updated[$role],
                ]);
            }
        }
    }
}
