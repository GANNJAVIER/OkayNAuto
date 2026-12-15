<?php

namespace App\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * When the shop is open (config okaynauto.store_hours): Monday to Saturday
 * 7 AM to 3 PM, Sunday 7 AM to 12 NN. Sales, returns, purchase orders,
 * deliveries and supplier returns are recorded only while it is open
 * (App\Http\Middleware\EnsureStoreOpen).
 */
class StoreHours
{
    /** ['07:00', '15:00'] for the given day. */
    public static function window(CarbonInterface $day): array
    {
        $hours = config('okaynauto.store_hours');

        return $day->isSunday() ? $hours['sunday'] : $hours['weekdays'];
    }

    public static function opensAt(CarbonInterface $day): Carbon
    {
        return Carbon::parse($day->toDateString().' '.self::window($day)[0]);
    }

    public static function closesAt(CarbonInterface $day): Carbon
    {
        return Carbon::parse($day->toDateString().' '.self::window($day)[1]);
    }

    public static function isOpen(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $at->gte(self::opensAt($at)) && $at->lt(self::closesAt($at));
    }

    /** The time moved inside that day's opening hours (for a delivery dated an earlier day). */
    public static function clamp(CarbonInterface $at): Carbon
    {
        $at = Carbon::parse($at);

        return $at->lt(self::opensAt($at)) ? self::opensAt($at)
            : ($at->gte(self::closesAt($at)) ? self::closesAt($at)->subMinute() : $at);
    }

    /** "Mon–Sat 7:00 AM – 3:00 PM, Sun 7:00 AM – 12:00 PM" */
    public static function label(): string
    {
        $hours = config('okaynauto.store_hours');
        $span = fn (array $w) => Carbon::parse($w[0])->format('g:i A').' – '.Carbon::parse($w[1])->format('g:i A');

        return 'Mon–Sat '.$span($hours['weekdays']).', Sun '.$span($hours['sunday']);
    }

    public static function closedMessage(): string
    {
        $now = now();
        $next = $now->lt(self::opensAt($now)) ? self::opensAt($now) : self::opensAt($now->copy()->addDay());

        return 'The shop is closed, so no transactions can be recorded now. Store hours: '.self::label()
            .'. It opens again '.($next->isToday() ? 'today' : $next->format('l')).' at '.$next->format('g:i A').'.';
    }
}
