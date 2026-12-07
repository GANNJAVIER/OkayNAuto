<?php

namespace App\Enums;

enum StockMovementType: string
{
    case StockIn = 'stock_in';
    case StockOut = 'stock_out';
    case Adjustment = 'adjustment';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::StockIn => 'Stock-In',
            self::StockOut => 'Stock-Out',
            self::Adjustment => 'Adjustment',
            self::Return => 'Return',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::StockIn => 'success',
            self::StockOut => 'primary',
            self::Adjustment => 'warning',
            self::Return => 'info',
        };
    }
}
