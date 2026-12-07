<?php

namespace App\Enums;

/**
 * User roles from the client requirements (Section 4, System Administration).
 * Detailed permissions are still pending; navigation uses these for visibility only.
 */
enum Role: string
{
    case Owner = 'owner';
    case Cashier = 'cashier';
    case InventoryBilling = 'inventory_billing';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Owner / Admin',
            self::Cashier => 'Cashier / Sales',
            self::InventoryBilling => 'Inventory / Billing',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Full access, costs, profit, reports, users, discounts, approvals and issued SOA corrections.',
            self::Cashier => 'Record sales, view selling prices and stock, print receipts. No cost/profit access.',
            self::InventoryBilling => 'Record deliveries, stock counts, billing and payments; prepare SOAs. Owner approval for corrections.',
        };
    }
}
