<?php

namespace App\Support;

use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * CSV downloads that open correctly in Excel (the shop's spreadsheet app).
 *
 * - UTF-8 with a byte order mark, so Excel shows ₱, ñ and – properly.
 * - Comma separated, every row ends with CRLF, quotes doubled (RFC 4180).
 * - A cell that starts with = + - @ (or a tab or carriage return) gets a leading ' so
 *   Excel shows it as text and never runs it as a formula.
 * - Rows are streamed, so a long list does not have to fit in memory.
 *
 * Give amounts as plain numbers (1234.5), not "₱1,234.50", so they can be
 * added up in Excel; give dates as Y-m-d H:i.
 *
 *     return Csv::download('audit-trail', ['Time', 'User'], $rows->map(fn ($r) => [$r->at, $r->user]));
 */
class Csv
{
    /**
     * @param  string  $name  file name without .csv, e.g. "audit-trail"; today's date is added
     *                        unless $dated is false (a report names its own dates)
     * @param  array<int, string>  $headings
     * @param  iterable<int, array<int, string|int|float|null>>  $rows
     */
    public static function download(string $name, array $headings, iterable $rows, bool $dated = true): StreamedResponse
    {
        $filename = $name.($dated ? '-'.today()->toDateString() : '').'.csv';

        return response()->streamDownload(function () use ($headings, $rows) {
            echo "\u{FEFF}".self::line($headings);
            foreach ($rows as $row) {
                echo self::line($row);
            }
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * One CSV line, ending with CRLF.
     *
     * @param  array<int, string|int|float|null>  $cells
     */
    public static function line(array $cells): string
    {
        return implode(',', array_map(self::cell(...), $cells))."\r\n";
    }

    private static function cell(string|int|float|null $value): string
    {
        if ($value === null) {
            return '';
        }
        if (! is_string($value)) {
            return (string) $value;
        }
        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $value = "'".$value;
        }

        return preg_match('/[",\r\n]/', $value) ? '"'.str_replace('"', '""', $value).'"' : $value;
    }
}
