<?php

namespace App\Enums;

/**
 * Status of a purchase order, worked out from its deliveries. An order is
 * never deleted: the owner cancels one that has not arrived, or closes the
 * rest of one that arrived only in part, with a reason.
 */
enum PurchaseOrderStatus: string
{
    case Ordered = 'ordered';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Ordered => 'Awaiting delivery',
            self::PartiallyReceived => 'Partially delivered',
            self::Received => 'Delivered',
            self::Closed => 'Closed short',
            self::Cancelled => 'Cancelled',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Ordered => 'info',
            self::PartiallyReceived => 'warning',
            self::Received => 'success',
            self::Closed, self::Cancelled => 'secondary',
        };
    }

    /**
     * Orders that can still receive deliveries.
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::Ordered, self::PartiallyReceived], true);
    }

    /**
     * @return array<string, string> value => label, for filters
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $s) => [$s->value => $s->label()])->all();
    }
}
