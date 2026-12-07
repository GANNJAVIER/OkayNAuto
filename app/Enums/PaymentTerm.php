<?php

namespace App\Enums;

/**
 * Supplier payment terms: immediate, or N days after delivery.
 */
enum PaymentTerm: int
{
    case Immediate = 0;
    case Net30 = 30;
    case Net60 = 60;
    case Net90 = 90;

    public function label(): string
    {
        return $this === self::Immediate ? 'Immediate' : $this->value.' days';
    }
}
