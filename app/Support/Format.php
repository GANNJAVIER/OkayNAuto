<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Display formatting helpers shared by views and components.
 */
class Format
{
    public static function money(float|int|string|null $amount, bool $symbol = true): string
    {
        $value = number_format((float) $amount, 2);

        return $symbol ? config('okaynauto.currency.symbol').$value : $value;
    }

    public static function date(CarbonInterface|string|null $date, string $format = 'M d, Y'): string
    {
        if ($date === null || $date === '') {
            return '—';
        }

        return ($date instanceof CarbonInterface ? $date : Carbon::parse($date))->format($format);
    }

    public static function number(float|int $value, int $decimals = 0): string
    {
        return number_format($value, $decimals);
    }
}
