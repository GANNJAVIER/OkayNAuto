<?php

namespace App\Enums;

/**
 * A supplier return sends stocked items back. The supplier either replaces
 * them (awaiting, then replaced) or credits them against its invoice.
 */
enum SupplierReturnStatus: string
{
    case AwaitingReplacement = 'awaiting_replacement';
    case Replaced = 'replaced';
    case Credited = 'credited';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingReplacement => 'Awaiting replacement',
            self::Replaced => 'Replaced',
            self::Credited => 'Credited',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::AwaitingReplacement => 'warning',
            self::Replaced => 'success',
            self::Credited => 'info',
        };
    }
}
