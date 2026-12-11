<?php

namespace App\Services\Sales;

use App\Enums\ReturnResolution;
use App\Enums\SaleStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The one calculation of the sales figures for a date range. The dashboard,
 * and later the Reports module, read their sales numbers from here, so a
 * number is the same on every screen.
 *
 * Rules (docs/CONVENTIONS.md, section 11):
 * - Cancelled sales do not count. A sale counts on the day it was made.
 * - Gross sales are the line totals at the prices stored on the sale.
 * - Net sales = gross - discounts - refunds. A refund counts on the day of
 *   the return, not the day of the sale.
 * - Cost uses the unit cost stored on each sale line, never today's cost, so
 *   a past period's profit does not change when a cost changes.
 * - A returned item put back in stock takes its cost back out; the
 *   replacement given in an exchange adds its cost. A damaged item that is
 *   refunded stays in cost: the shop lost it.
 */
class SalesFigures
{
    public function __construct(
        private SaleService $sales,
        private ReturnService $returns,
    ) {}

    /**
     * Totals for the days from $from to $to (Y-m-d, both included).
     *
     * @return array{sales: int, gross: float, discounts: float, refunds: float, net: float, cost: float, profit: float, margin: ?float}
     */
    public function between(string $from, string $to): array
    {
        $sales = $this->sales->list(['from' => $from, 'to' => $to])->where('status', '!==', SaleStatus::Cancelled);
        $returns = $this->returns->list(['from' => $from, 'to' => $to]);

        $gross = round($sales->sum('subtotal'), 2);
        $discounts = round($sales->sum('discount'), 2);
        $refunds = round($returns->sum('refund_total'), 2);
        $net = round($gross - $discounts - $refunds, 2);
        $cost = round($sales->sum('cost') + $this->returnedCost($returns), 2);

        return [
            'sales' => $sales->count(),
            'gross' => $gross,
            'discounts' => $discounts,
            'refunds' => $refunds,
            'net' => $net,
            'cost' => $cost,
            'profit' => round($net - $cost, 2),
            'margin' => $net > 0 ? round(($net - $cost) / $net * 100, 1) : null,
        ];
    }

    /**
     * Net sales per day from $from to $to (charts). Ranges longer than
     * 62 days are shown per month instead, so a chart stays readable.
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public function daily(string $from, string $to): array
    {
        $start = Carbon::parse($from);
        $end = Carbon::parse($to);
        $monthly = $start->diffInDays($end) > 62;
        $labels = $values = [];

        for ($day = $start->copy(); $day->lte($end); $monthly ? $day->addMonthNoOverflow()->startOfMonth() : $day->addDay()) {
            $last = $monthly ? $day->copy()->endOfMonth()->min($end) : $day;
            $labels[] = $day->format($monthly ? 'M Y' : 'M j');
            $values[] = $this->between($day->toDateString(), $last->toDateString())['net'];
        }

        return ['labels' => $labels, 'values' => $values];
    }

    /**
     * Cost that returns put back (restocked items) or add (exchange replacements).
     */
    private function returnedCost(Collection $returns): float
    {
        return $returns->flatMap(fn ($r) => $r->items)->sum(function ($item) {
            $cost = $item->quantity * $item->unit_cost;
            $replacement = $item->resolution === ReturnResolution::Exchange ? $cost : 0.0;
            $restocked = $item->condition->restocks() ? $cost : 0.0;

            return $replacement - $restocked;
        });
    }
}
