<?php

namespace App\Services\Reports;

use App\Support\Format;
use BackedEnum;
use Illuminate\Support\Collection;

/**
 * One report table: its columns, rows and totals. The same object is shown on
 * the screen (reports/_report.blade.php), printed, and downloaded as CSV, so
 * the three always show the same numbers.
 *
 * Columns are keyed by row key: ['qty' => Report::column('Qty sold', 'int')].
 * Types: text, code (a reference or SKU such as INV-D-0552: never split across
 * lines), int, money, percent, date (Y-m-d), datetime (Y-m-d H:i).
 * An enum value shows its label(). A row may carry '_link' => url for its first
 * column. Columns marked owner are cost and profit: shown only with the
 * reports_profit permission (ReportController uses withoutOwnerColumns()).
 */
final class Report
{
    /**
     * @param  array<string, array{label: string, type: string, owner: bool}>  $columns
     * @param  Collection<int, array<string, mixed>>  $rows
     * @param  array<string, mixed>|null  $totals  values for some columns; the first column says "Total"
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly array $columns,
        public readonly Collection $rows,
        public readonly ?array $totals = null,
        public readonly ?string $note = null,
        public readonly string $empty = 'Nothing to show for these dates.',
    ) {}

    /**
     * @return array{label: string, type: string, owner: bool}
     */
    public static function column(string $label, string $type = 'text', bool $owner = false): array
    {
        return ['label' => $label, 'type' => $type, 'owner' => $owner];
    }

    /**
     * The same table without its cost and profit columns, on screen and in the CSV.
     */
    public function withoutOwnerColumns(): self
    {
        $columns = array_filter($this->columns, fn (array $column) => ! $column['owner']);
        $totals = $this->totals === null ? null : array_intersect_key($this->totals, $columns);

        return new self($this->key, $this->title, $columns, $this->rows, $totals, $this->note, $this->empty);
    }

    public function isNumeric(string $key): bool
    {
        return in_array($this->columns[$key]['type'], ['int', 'money', 'percent'], true);
    }

    /**
     * Dates, times and codes stay on one line, on screen and on paper.
     */
    public function isUnbroken(string $key): bool
    {
        return in_array($this->columns[$key]['type'], ['code', 'date', 'datetime'], true);
    }

    /**
     * A value as the screen and paper show it.
     */
    public function display(string $key, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($this->columns[$key]['type']) {
            'int' => Format::number($value),
            'money' => Format::money($value),
            'percent' => Format::number($value, 1).'%',
            'date' => Format::date($value),
            'datetime' => Format::date($value, 'M d, Y g:i A'),
            default => (string) self::plain($value),
        };
    }

    /**
     * An enum as its label (every App\Enums case has label()), anything else as it is.
     */
    private static function plain(mixed $value): mixed
    {
        return $value instanceof BackedEnum && method_exists($value, 'label') ? $value->label() : $value;
    }

    /**
     * @return array<int, string>
     */
    public function headings(): array
    {
        return array_column($this->columns, 'label');
    }

    /**
     * Rows for the CSV, then the totals row: plain numbers (no ₱ or commas),
     * so Excel can add them up, and enum labels instead of codes.
     *
     * @return Collection<int, array<int, string|int|float|null>>
     */
    public function csvRows(): Collection
    {
        $line = fn (array $row) => array_map(function (string $key) use ($row) {
            $value = $row[$key] ?? null;

            return self::plain($value);
        }, array_keys($this->columns));

        $rows = $this->rows->map($line);

        if ($this->totals !== null) {
            $first = array_key_first($this->columns);
            $rows->push($line([$first => 'Total'] + $this->totals));
        }

        return $rows;
    }
}
