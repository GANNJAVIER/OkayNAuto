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
     * Status for a quantity on hand against the product's own low-stock level
     * (products.low_stock_level, set by the owner: FR-INV-10).
     */
    public static function for(int $stock, int $lowStockLevel): self
    {
        return match (true) {
            $stock <= 0 => self::Out,
            self::isLow($stock, $lowStockLevel) => self::Low,
            default => self::InStock,
        };
    }

    /**
     * True when a product needs reordering (low or out of stock): at or below
     * its own low-stock level.
     */
    public static function isLow(int $stock, int $lowStockLevel): bool
    {
        return $stock <= $lowStockLevel;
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
