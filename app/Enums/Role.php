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
            self::InventoryBilling => 'Inventory',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Owner => 'Full access, costs, profit, reports, users, discounts, approvals and issued SOA corrections.',
            self::Cashier => 'Record sales, view selling prices and stock, print receipts. No cost/profit access.',
            self::InventoryBilling => 'Record deliveries, supplier returns, stock counts and adjustments; pay supplier invoices. No customers or billing.',
        };
    }

    /**
     * Badge colour, used by <x-status-badge :status="$user->role" />.
     */
    public function color(): string
    {
        return match ($this) {
            self::Owner => 'primary',
            self::Cashier => 'info',
            self::InventoryBilling => 'light',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Owner => 'shield-lock',
            self::Cashier => 'receipt',
            self::InventoryBilling => 'box-seam',
        };
    }

    /**
     * @return array<string, string> value => label, for <x-form.select>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $role) => [$role->value => $role->label()])->all();
    }
}
