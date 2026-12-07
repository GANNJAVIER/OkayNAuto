<?php

namespace App\Enums;

enum SaleStatus: string
{
    case Completed = 'completed';
    case PartiallyReleased = 'partially_released';
    case Pending = 'pending';
    case Cancelled = 'cancelled';
    case Returned = 'returned';

    public function label(): string
    {
        return ucwords(str_replace('_', ' ', $this->value));
    }

    public function color(): string
    {
        return match ($this) {
            self::Completed => 'success',
            self::PartiallyReleased => 'warning',
            self::Pending => 'secondary',
            self::Cancelled => 'danger',
            self::Returned => 'dark',
        };
    }
}
