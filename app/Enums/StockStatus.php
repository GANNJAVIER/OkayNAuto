<?php

namespace App\Enums;

use App\Services\Dashboard\DashboardService;

/**
 * Stock level of a product, derived from its quantity on hand.
 */
enum StockStatus: string
{
    case InStock = 'in_stock';
    case Low = 'low';
    case Out = 'out';

    /**
     * Status for a quantity on hand. Uses the same placeholder threshold
     * as the dashboard until per-product minimum levels are approved.
     */
    public static function for(int $stock): self
    {
        return match (true) {
            $stock <= 0 => self::Out,
            $stock <= DashboardService::LOW_STOCK_THRESHOLD => self::Low,
            default => self::InStock,
        };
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
