<?php

namespace App\Enums;

/**
 * Status of a sale. Completed sales are never deleted: a cashier requests a
 * cancellation with a reason and the owner approves or rejects it.
 */
enum SaleStatus: string
{
    case Completed = 'completed';
    case PartiallyReleased = 'partially_released';
    case CancelRequested = 'cancel_requested';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Completed',
            self::PartiallyReleased => 'Pending items',
            self::CancelRequested => 'Cancellation requested',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Completed => 'success',
            self::PartiallyReleased => 'warning',
            self::CancelRequested => 'info',
            self::Cancelled => 'secondary',
        };
    }
}
