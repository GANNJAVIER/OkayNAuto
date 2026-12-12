<?php

namespace App\Support;

/**
 * A chart's figures in one or two sentences, for screen readers: <x-chart> puts
 * it in the canvas's aria-label, because a canvas has no text of its own.
 *
 *   Bar or line: "Net sales: total ₱9,850.00; highest ₱2,300.00 on Dec 5; lowest ₱0.00 on Dec 6."
 *   Doughnut or pie: "Current ₱4,200.00 (60%); 1–30 days ₱2,800.00 (40%). Total ₱7,000.00."
 */
class ChartSummary
{
    /**
     * @param  list<string>  $labels
     * @param  list<array{label?: string, data: list<float|int|null>}>  $datasets
     */
    public static function describe(string $type, array $labels, array $datasets, bool $currency = false): string
    {
        $format = fn (float|int $value): string => $currency ? Format::money($value) : Format::number($value, is_float($value) && floor($value) != $value ? 2 : 0);

        $values = array_map(fn (array $set) => array_map(fn ($v) => (float) ($v ?? 0), $set['data'] ?? []), $datasets);
        if ($labels === [] || array_sum(array_map('count', $values)) === 0) {
            return 'No figures to show.';
        }

        if (in_array($type, ['doughnut', 'pie'], true)) {
            $data = $values[0];
            $total = array_sum($data);
            $parts = [];
            foreach ($labels as $i => $label) {
                $value = $data[$i] ?? 0.0;
                $share = $total > 0 ? ' ('.round($value / $total * 100).'%)' : '';
                $parts[] = $label.' '.$format($value).$share;
            }

            return implode('; ', $parts).'. Total '.$format($total).'.';
        }

        $sentences = [];
        foreach ($values as $i => $data) {
            if ($data === []) {
                continue;
            }
            $high = array_keys($data, max($data))[0];
            $low = array_keys($data, min($data))[0];
            $name = $datasets[$i]['label'] ?? null;
            $sentences[] = ($name ? $name.': ' : '').'total '.$format(array_sum($data))
                .'; highest '.$format($data[$high]).' on '.($labels[$high] ?? '?')
                .'; lowest '.$format($data[$low]).' on '.($labels[$low] ?? '?').'.';
        }

        $span = count($labels) > 1 ? count($labels).' points from '.$labels[0].' to '.end($labels).'. ' : '';

        return $span.implode(' ', $sentences);
    }
}
