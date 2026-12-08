<?php

namespace App\Enums;

/**
 * Supplier payment terms, counted from the delivery date.
 * The client's suppliers use immediate payment or 30, 60 or 90 days.
 */
enum PaymentTerm: string
{
    case Immediate = 'immediate';
    case Net30 = 'net30';
    case Net60 = 'net60';
    case Net90 = 'net90';

    public function label(): string
    {
        return match ($this) {
            self::Immediate => 'Immediate',
            default => $this->days().' days',
        };
    }

    /**
     * Days after delivery before payment is due.
     */
    public function days(): int
    {
        return match ($this) {
            self::Immediate => 0,
            self::Net30 => 30,
            self::Net60 => 60,
            self::Net90 => 90,
        };
    }

    public function color(): string
    {
        return $this === self::Immediate ? 'info' : 'light';
    }

    /**
     * @return array<string, string> value => label, for <x-form.select>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $term) => [$term->value => $term->label()])->all();
    }
}
