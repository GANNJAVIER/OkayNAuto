<?php

namespace App\Enums;

/**
 * Status of a receivable (customer) or payable (supplier) balance.
 */
enum BalanceStatus: string
{
    case Paid = 'paid';
    case Partial = 'partial';
    case Unpaid = 'unpaid';
    case Overdue = 'overdue';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Paid => 'success',
            self::Partial => 'warning',
            self::Unpaid => 'secondary',
            self::Overdue => 'danger',
        };
    }
}
