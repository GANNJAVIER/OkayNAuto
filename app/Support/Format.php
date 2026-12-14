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

    /**
     * A list cut to its first few: "SR-0071, SR-0098, SR-0118 and 117 more". A payment
     * of a month's credit sales can pay over a hundred receipts.
     *
     * @param  iterable<int, string>  $items
     */
    public static function list(iterable $items, int $show = 3): string
    {
        $items = collect($items)->values();
        if ($items->count() <= $show + 1) {
            return $items->join(', ');
        }

        return $items->take($show)->join(', ').' and '.number_format($items->count() - $show).' more';
    }
}
