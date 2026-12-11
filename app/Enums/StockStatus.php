<?php

namespace App\Enums;

/**
 * Stock level of a product, derived from its quantity on hand.
 */
enum StockStatus: string
{
    case InStock = 'in_stock';
    case Low = 'low';
    case Out = 'out';

    /**
     * Status for a quantity on hand, using config('okaynauto.low_stock_level')
     * until per-product minimum levels are approved.
     */
    public static function for(int $stock): self
    {
        return match (true) {
            $stock <= 0 => self::Out,
            self::isLow($stock) => self::Low,
            default => self::InStock,
        };
    }

    /**
     * True when a product needs reordering (low or out of stock). The one
     * place the low-stock level is read.
     */
    public static function isLow(int $stock): bool
    {
        return $stock <= (int) config('okaynauto.low_stock_level');
    }

    public function label(): string
    {
        return match ($this) {
            self::InStock => 'In stock',
            self::Low => 'Low stock',
            self::Out => 'Out of stock',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::InStock => 'success',
            self::Low => 'warning',
            self::Out => 'danger',
        };
    }
}
