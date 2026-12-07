<?php

namespace App\Services\Admin;

use App\Enums\Role;
use App\Support\SampleData;
use Illuminate\Support\Collection;

class UserService
{
    public function all(): Collection
    {
        return SampleData::collect([
            ['id' => 1, 'name' => 'Store Owner', 'username' => 'owner', 'role' => Role::Owner, 'active' => true, 'last_login' => '2026-12-07 08:01'],
            ['id' => 2, 'name' => 'Family Member 1', 'username' => 'cashier', 'role' => Role::Cashier, 'active' => true, 'last_login' => '2026-12-07 08:30'],
            ['id' => 3, 'name' => 'Family Member 2', 'username' => 'inventory', 'role' => Role::InventoryBilling, 'active' => true, 'last_login' => '2026-12-06 13:12'],
        ]);
    }

    /**
     * Draft permission matrix (detailed permissions are still to be finalized).
     *
     * @return array<string, array<string, bool>>
     */
    public function permissionMatrix(): array
    {
        return [
            'View cost and profit' => ['owner' => true, 'cashier' => false, 'inventory_billing' => false],
            'Record sales and print receipts' => ['owner' => true, 'cashier' => true, 'inventory_billing' => false],
            'Record deliveries and stock counts' => ['owner' => true, 'cashier' => false, 'inventory_billing' => true],
            'Prepare SOAs and record payments' => ['owner' => true, 'cashier' => false, 'inventory_billing' => true],
            'Approve returns, cancellations and corrections' => ['owner' => true, 'cashier' => false, 'inventory_billing' => false],
            'Correct issued SOAs' => ['owner' => true, 'cashier' => false, 'inventory_billing' => false],
            'Manage users and backups' => ['owner' => true, 'cashier' => false, 'inventory_billing' => false],
        ];
    }
}
