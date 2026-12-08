<?php

namespace App\Enums;

/**
 * Direction of a stock movement. The source (Delivery, Sale, Physical count, …)
 * is stored separately and says what caused it.
 */
enum MovementType: string
{
    case StockIn = 'stock_in';
    case StockOut = 'stock_out';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::StockIn => 'Stock in',
            self::StockOut => 'Stock out',
            self::Adjustment => 'Adjustment',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::StockIn => 'success',
            self::StockOut => 'danger',
            self::Adjustment => 'secondary',
        };
    }
}
