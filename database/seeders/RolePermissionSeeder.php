<?php

namespace Database\Seeders;

use App\Services\Admin\RoleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Seeder;

/**
 * Each editable role starts at the default levels in RoleService::catalog().
 */
class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $updated = ['cashier' => '2026-11-20 17:15', 'inventory_billing' => '2026-09-01 08:30'];

        foreach (RoleService::EDITABLE_ROLES as $role) {
            foreach (RoleService::catalog() as $key => $permission) {
                DB::table('role_permissions')->insert([
                    'role' => $role,
                    'permission' => $key,
                    'level' => $permission['defaults'][$role]->value,
                    'updated_by' => 1,
                    'updated_at' => $updated[$role],
                ]);
            }
        }
    }
}
