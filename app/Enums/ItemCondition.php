<?php

namespace App\Enums;

/**
 * Condition of a returned item. Only sellable items go back into stock;
 * damaged ones are set aside (for a supplier return or disposal).
 */
enum ItemCondition: string
{
    case Sellable = 'sellable';
    case Damaged = 'damaged';

    public function label(): string
    {
        return match ($this) {
            self::Sellable => 'Sellable, back to stock',
            self::Damaged => 'Damaged, set aside',
        };
    }

    public function restocks(): bool
    {
        return $this === self::Sellable;
    }

    public function color(): string
    {
        return match ($this) {
            self::Sellable => 'success',
            self::Damaged => 'danger',
        };
    }
}
