<?php

namespace App\Enums;

/**
 * How money is paid (not to be confused with PaymentType, which says whether a
 * sale was cash or credit). The store takes and pays only cash and checks:
 * - a walk-in customer pays a sale in cash (the New Sale screen);
 * - a trusted customer pays their balance, or pays ahead, by cash or check;
 * - the owner pays suppliers by check only (forSuppliers()).
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Check = 'check';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Check => 'Check',
        };
    }

    /**
     * How the owner pays a supplier: a check handed to the supplier's agent
     * at the store. Suppliers are never paid in cash.
     *
     * @return list<self>
     */
    public static function forSuppliers(): array
    {
        return [self::Check];
    }
}
