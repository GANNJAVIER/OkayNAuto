<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * Turns sample arrays into objects shaped like future Eloquent results.
 *
 * Associative arrays become objects (`$product->name`), lists become
 * Collections (`$order->items->sum('total')`) and enums are kept as-is.
 * Views written against this output keep working when services switch
 * to real models.
 *
 * Frontend-first phase only: delete once every service queries PostgreSQL.
 */
class SampleData
{
    /**
     * The "today" the sample data is written around, so due dates, overdue
     * days and aging stay the same whatever day the app runs. Real data uses
     * today() instead.
     */
    public const TODAY = '2026-12-07';

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    public static function collect(array $rows): Collection
    {
        return collect($rows)->map(fn (array $row) => self::object($row));
    }

    /**
     * @param  array<string, mixed>  $row
     */
    public static function object(array $row): object
    {
        $object = new \stdClass;

        foreach ($row as $key => $value) {
            $object->{$key} = self::convert($value);
        }

        return $object;
    }

    private static function convert(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (array_is_list($value)) {
            return collect($value)->map(fn ($item) => self::convert($item));
        }

        return self::object($value);
    }
}
