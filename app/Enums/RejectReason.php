<?php

namespace App\Enums;

/**
 * Why delivered items were refused at receiving. Rejected items go back with
 * the driver: they are not stocked and not paid for.
 */
enum RejectReason: string
{
    case Damaged = 'damaged';
    case WrongItem = 'wrong_item';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Damaged => 'Damaged or leaking',
            self::WrongItem => 'Wrong item or size',
            self::Expired => 'Expired',
        };
    }

    /**
     * @return array<string, string> value => label, for <x-form.select>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $r) => [$r->value => $r->label()])->all();
    }
}
