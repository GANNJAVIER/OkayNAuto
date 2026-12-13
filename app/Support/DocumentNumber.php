<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Printed numbers of the store's documents: a prefix, a dash and a number
 * padded with zeros, e.g. SR-0154 (sale receipt), RT-0012 (sales return),
 * PO-0062 (purchase order), DR-0031 (delivery), SRN-0004 (supplier return),
 * ADJ-0009 (stock adjustment). Every module builds and reads its numbers
 * here, so they all look alike.
 */
final class DocumentNumber
{
    public const DIGITS = 4;

    /**
     * make('DR', 31) → "DR-0031". Numbers past 9999 simply get longer.
     */
    public static function make(string $prefix, int $id, int $digits = self::DIGITS): string
    {
        return $prefix.'-'.str_pad((string) $id, $digits, '0', STR_PAD_LEFT);
    }

    /**
     * The number inside a document number: id('DR-0031') → 31.
     */
    public static function id(string $number): int
    {
        return (int) substr($number, strrpos($number, '-') + 1);
    }

    /**
     * Takes the next number for a prefix: next('SR') → "SR-0168".
     *
     * One INSERT … ON CONFLICT … RETURNING statement: PostgreSQL locks the
     * prefix's row while it counts, so two counters saving at the same moment
     * always get different numbers. Call it inside the transaction that saves
     * the document; if that transaction fails, the number is not used up.
     */
    public static function next(string $prefix): string
    {
        $number = DB::selectOne(
            'INSERT INTO document_sequences (prefix, last_number) VALUES (?, 1)
             ON CONFLICT (prefix) DO UPDATE SET last_number = document_sequences.last_number + 1
             RETURNING last_number',
            [$prefix],
        )->last_number;

        return self::make($prefix, (int) $number);
    }

    /**
     * The number the next document would get, for showing on a form ("ADJ-0010").
     * It takes nothing: next() gives the real number when the form is saved.
     */
    public static function peek(string $prefix): string
    {
        $last = DB::table('document_sequences')->where('prefix', $prefix)->value('last_number');

        return self::make($prefix, (int) $last + 1);
    }
}
