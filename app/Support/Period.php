<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * A date range picked with <x-period-picker>: today, this week (from Monday),
 * this month, or custom dates (?period=custom&from=Y-m-d&to=Y-m-d). The
 * dashboard uses it, and the Reports module will too, so every screen agrees
 * on what "this week" means.
 *
 * Bad or missing dates fall back to the default period instead of an error,
 * because the values come from the URL. Dates in the wrong order are swapped,
 * and a custom range is at most MAX_DAYS long (counted back from "to").
 */
final class Period
{
    public const PRESETS = ['today' => 'Today', 'week' => 'This week', 'month' => 'This month'];

    public const MAX_DAYS = 366;

    private function __construct(
        public readonly string $key,
        public readonly string $from,
        public readonly string $to,
    ) {}

    public static function fromRequest(Request $request, string $default = 'today'): self
    {
        $key = $request->query('period');

        if ($key === 'custom') {
            $from = self::date($request->query('from'));
            $to = self::date($request->query('to'));

            if ($from && $to) {
                [$from, $to] = $from->lte($to) ? [$from, $to] : [$to, $from];
                $from = $from->max($to->copy()->subDays(self::MAX_DAYS - 1));

                return new self('custom', $from->toDateString(), $to->toDateString());
            }
        }

        return self::preset(is_string($key) && isset(self::PRESETS[$key]) ? $key : $default);
    }

    public static function preset(string $key): self
    {
        $today = Carbon::parse(SampleData::TODAY);

        return match ($key) {
            'week' => new self('week', $today->copy()->startOfWeek(Carbon::MONDAY)->toDateString(), $today->toDateString()),
            'month' => new self('month', $today->copy()->startOfMonth()->toDateString(), $today->toDateString()),
            default => new self('today', $today->toDateString(), $today->toDateString()),
        };
    }

    /**
     * "Today", "This week", "This month" or "Custom dates".
     */
    public function name(): string
    {
        return self::PRESETS[$this->key] ?? 'Custom dates';
    }

    /**
     * The dates in words: "Dec 7, 2026" or "Dec 1 – Dec 7, 2026".
     */
    public function dates(): string
    {
        return self::describe($this->from, $this->to);
    }

    /**
     * Any two Y-m-d dates in words, as dates() writes them.
     */
    public static function describe(string $fromDate, string $toDate): string
    {
        $from = Carbon::parse($fromDate);
        $to = Carbon::parse($toDate);

        if ($fromDate === $toDate) {
            return $to->format('M j, Y');
        }

        return $from->format($from->year === $to->year ? 'M j' : 'M j, Y').' – '.$to->format('M j, Y');
    }

    /**
     * The range for a chart of this period: at least $days days, ending on "to",
     * so "Today" still shows a week of context.
     *
     * @return array{0: string, 1: string}
     */
    public function chartRange(int $days = 7): array
    {
        $earliest = Carbon::parse($this->to)->subDays($days - 1);

        return [Carbon::parse($this->from)->min($earliest)->toDateString(), $this->to];
    }

    private static function date(mixed $value): ?Carbon
    {
        if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $value));

        return checkdate($month, $day, $year) ? Carbon::createFromDate($year, $month, $day)->startOfDay() : null;
    }
}
