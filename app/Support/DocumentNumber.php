<?php

namespace App\Support;

/**
 * Printed numbers of the store's documents: a prefix, a dash and the record's
 * id padded with zeros, e.g. SR-0154 (sale receipt), RT-0012 (sales return),
 * PO-0062 (purchase order), DR-0031 (delivery), SRN-0004 (supplier return),
 * ADJ-0009 (stock adjustment). Every module builds and reads its numbers
 * here, so they all look alike.
 */
final class DocumentNumber
{
    public const DIGITS = 4;

    /**
     * make('DR', 31) → "DR-0031". Ids past 9999 simply get longer.
     */
    public static function make(string $prefix, int $id, int $digits = self::DIGITS): string
    {
        return $prefix.'-'.str_pad((string) $id, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * The id inside a number: id('DR-0031') → 31.
     */
    public static function id(string $number): int
    {
        return (int) substr($number, strrpos($number, '-') + 1);
    }
}
