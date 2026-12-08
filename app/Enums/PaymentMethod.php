<?php

namespace App\Enums;

/**
 * How a payment was made. Payments are recorded, not processed online.
 */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case BankTransfer = 'bank_transfer';
    case Check = 'check';
    case GCash = 'gcash';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::BankTransfer => 'Bank transfer',
            self::Check => 'Check',
            self::GCash => 'GCash',
        };
    }

    /**
     * @return array<string, string> value => label, for <x-form.select>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $method) => [$method->value => $method->label()])->all();
    }
}
