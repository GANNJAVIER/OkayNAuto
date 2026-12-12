<?php

namespace App\Enums;

/**
 * What the customer gets for a returned item: their money back (at the price
 * stored on the original sale line) or the same item in exchange.
 */
enum ReturnResolution: string
{
    case Refund = 'refund';
    case Exchange = 'exchange';

    public function label(): string
    {
        return match ($this) {
            self::Refund => 'Refund',
            self::Exchange => 'Exchange',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Refund => 'warning',
            self::Exchange => 'info',
        };
    }
}
