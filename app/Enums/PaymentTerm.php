<?php

namespace App\Enums;

/**
 * Supplier payment terms: how many days after the delivery the owner pays the
 * supplier's agent (by check or cash). Each supplier has one, and every
 * invoice from that supplier is due that many days after it was delivered.
 * The client's suppliers give 30, 60, 90 or 120 days; none is paid on delivery.
 */
enum PaymentTerm: string
{
    case Net30 = 'net30';
    case Net60 = 'net60';
    case Net90 = 'net90';
    case Net120 = 'net120';

    public function label(): string
    {
        return $this->days().' days';
    }

    /**
     * Days after delivery before payment is due.
     */
    public function days(): int
    {
        return match ($this) {
            self::Net30 => 30,
            self::Net60 => 60,
            self::Net90 => 90,
            self::Net120 => 120,
        };
    }

    public function color(): string
    {
        return 'light';
    }

    /**
     * @return array<string, string> value => label, for <x-form.select>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $term) => [$term->value => $term->label()])->all();
    }
}
