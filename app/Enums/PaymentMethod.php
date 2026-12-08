<?php

namespace App\Enums;

/**
 * How a customer paid their balance (not to be confused with PaymentType,
 * which says whether a sale was cash or credit).
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Check = 'check';
    case BankTransfer = 'bank_transfer';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::Check => 'Check',
            self::BankTransfer => 'Bank transfer',
        };
    }
}
