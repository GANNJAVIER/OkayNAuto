<?php

namespace App\Services\Sales;

use App\Enums\PaymentType;
use App\Enums\ReturnResolution;
use App\Services\Inventory\ProductService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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
 *
 * The sales are added up in the database by the stored functions
 * sales_figures(), sales_by_product() and sales_by_payment_type() (migration
 * create_read_functions), so a range of a million sales is one query. Returns
 * are few and are added up here.
 */
class SalesFigures
{
    public function __construct(
        private ReturnService $returns,
        private ProductService $products,
    ) {}

    /**
     * Totals for the days from $from to $to (Y-m-d, both included).
     *
     * @return array{sales: int, gross: float, discounts: float, refunds: float, net: float, cost: float, profit: float, margin: ?float}
     */
    public function between(string $from, string $to): array
    {
        return $this->totals($this->figures($from, $to)->first(), $this->returns->list(['from' => $from, 'to' => $to]));
    }

    /**
     * Net sales per day from $from to $to (charts). Ranges longer than
     * 62 days are shown per month instead, so a chart stays readable.
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public function daily(string $from, string $to): array
    {
        $rows = $this->breakdown($from, $to, Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 62 ? 'month' : 'day');

        return ['labels' => $rows->pluck('short')->all(), 'values' => $rows->pluck('net')->all()];
    }

    /**
     * The figures of between() for each day, week (from Monday) or month from
     * $from to $to. The first and last parts are cut to the range, so the
     * parts always add up to between($from, $to).
     *
     * @param  'day'|'week'|'month'  $by
     * @return Collection<int, object> label, short (for charts), from, to, and the keys of between()
     */
    public function breakdown(string $from, string $to, string $by = 'day'): Collection
    {
        $sales = $this->figures($from, $to, $by)->keyBy('part');
        $returns = $this->returns->list(['from' => $from, 'to' => $to]);
        $end = Carbon::parse($to);
        $parts = collect();

        for ($start = Carbon::parse($from); $start->lte($end); $start = $last->copy()->addDay()) {
            $last = (match ($by) {
                'week' => $start->copy()->endOfWeek(Carbon::SUNDAY),
                'month' => $start->copy()->endOfMonth(),
                default => $start->copy(),
            })->startOfDay()->min($end);
            [$a, $b] = [$start->toDateString(), $last->toDateString()];
            $inPart = fn ($record) => substr($record->date, 0, 10) >= $a && substr($record->date, 0, 10) <= $b;

            $parts->push((object) ([
                'label' => match ($by) {
                    'week' => $a === $b ? $start->format('M j') : $start->format('M j').' – '.$last->format('M j'),
                    'month' => $start->format('F Y'),
                    default => $start->format('D, M j'),
                },
                'short' => $start->format($by === 'month' ? 'M Y' : 'M j'), // chart labels

                'from' => $a,
                'to' => $b,
            ] + $this->totals($sales->get(self::partOf($a, $by)), $returns->filter($inPart))));
        }

        return $parts;
    }

    /**
     * Products sold from $from to $to, most sold first: quantity, sales (line
     * totals at the receipt prices) and cost (the stored unit costs). Sale-wide
     * discounts and refunds are not split by product: see between() for those.
     *
     * @return Collection<int, object> product_id, product, sku, unit, quantity, sales, cost, profit
     */
    public function byProduct(string $from, string $to): Collection
    {
        $products = $this->products->list()->keyBy('id');

        return collect(DB::select('SELECT * FROM sales_by_product(?::date, ?::date)', [$from, $to]))
            ->map(function ($row) use ($products) {
                $product = $products[(int) $row->product_id];
                $sales = round((float) $row->sales, 2);
                $cost = round((float) $row->cost, 2);

                return (object) [
                    'product_id' => (int) $row->product_id,
                    'product' => $product->name,
                    'sku' => $product->sku,
                    'unit' => $product->unit,
                    'quantity' => (int) $row->quantity,
                    'sales' => $sales,
                    'cost' => $cost,
                    'profit' => round($sales - $cost, 2),
                ];
            })
            ->sortBy([['quantity', 'desc'], ['sales', 'desc']])
            ->values();
    }

    /**
     * Cash and credit sales from $from to $to: number of sales and amount
     * after discounts (before refunds).
     *
     * @return Collection<int, object> type (PaymentType), sales, amount
     */
    public function byPaymentType(string $from, string $to): Collection
    {
        $rows = collect(DB::select('SELECT * FROM sales_by_payment_type(?::date, ?::date)', [$from, $to]))->keyBy('payment_type');

        return collect(PaymentType::cases())->map(fn (PaymentType $type) => (object) [
            'type' => $type,
            'sales' => (int) ($rows[$type->value]->sales ?? 0),
            'amount' => round((float) ($rows[$type->value]->amount ?? 0), 2),
        ]);
    }

    /**
     * Counted sales (not cancelled) from $from to $to, added up by the database:
     * one row, or one per day, week or month (part = its first day).
     *
     * @param  'day'|'week'|'month'|null  $by
     * @return Collection<int, object> part, sales, gross, discounts, cost
     */
    private function figures(string $from, string $to, ?string $by = null): Collection
    {
        return collect(DB::select('SELECT * FROM sales_figures(?::date, ?::date, ?)', [$from, $to, $by]));
    }

    /**
     * The first day of the day, week (Monday) or month a day is in, as sales_figures() groups.
     */
    private static function partOf(string $day, string $by): string
    {
        return match ($by) {
            'week' => Carbon::parse($day)->startOfWeek(Carbon::MONDAY)->toDateString(),
            'month' => Carbon::parse($day)->startOfMonth()->toDateString(),
            default => $day,
        };
    }

    /**
     * @param  ?object  $sales  a row of sales_figures(), or null when nothing was sold
     * @return array{sales: int, gross: float, discounts: float, refunds: float, net: float, cost: float, profit: float, margin: ?float}
     */
    private function totals(?object $sales, Collection $returns): array
    {
        $gross = round((float) ($sales->gross ?? 0), 2);
        $discounts = round((float) ($sales->discounts ?? 0), 2);
        $refunds = round($returns->sum('refund_total'), 2);
        $net = round($gross - $discounts - $refunds, 2);
        $cost = round((float) ($sales->cost ?? 0) + $this->returnedCost($returns), 2);

        return [
            'sales' => (int) ($sales->sales ?? 0),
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
