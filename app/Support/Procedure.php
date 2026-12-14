<?php

namespace App\Support;

use BackedEnum;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Calls a stored procedure: the website writes only through them
 * (database/migrations/2026_12_15_000500_create_write_procedures.php).
 *
 *     Procedure::call('category_add', ['actor' => auth()->id(), 'name' => 'Filters']);
 *     $id = Procedure::call('customer_add', [..., 'id' => null])->p_id;
 *
 * Arguments are named (p_ is added), so their order does not matter. Arrays go
 * in as JSON, enums as their value. The procedure's INOUT arguments come back
 * as one row (p_id, p_number, …).
 *
 * A refusal by the procedure (SQLSTATE OKN01, the form field in HINT) or by a
 * trigger (check_violation, e.g. stock below zero) becomes a ValidationException,
 * so the form shows it like any other validation message.
 */
class Procedure
{
    /** SQLSTATE of the procedures' own refusals (okn_fail()). */
    public const REFUSED = 'OKN01';

    /**
     * @param  array<string, mixed>  $arguments  name (without p_) => value
     * @param  string  $field  the form field a refusal goes to when it names none
     */
    public static function call(string $name, array $arguments = [], string $field = 'form'): ?object
    {
        if (! preg_match('/^[a-z_]+$/', $name)) {
            throw new \InvalidArgumentException("Not a procedure name: $name");
        }

        $placeholders = implode(', ', array_map(fn (string $argument) => "p_{$argument} => ?", array_keys($arguments)));
        $bindings = array_map(fn ($value) => match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value), $value instanceof \stdClass => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            $value instanceof BackedEnum => $value->value,
            default => $value,
        }, array_values($arguments));

        try {
            return DB::selectOne("CALL {$name}({$placeholders})", $bindings);
        } catch (QueryException $e) {
            throw self::refusal($e, $field) ?? $e;
        }
    }

    /**
     * The procedure's or trigger's message as a form error, or null for any other error.
     */
    public static function refusal(QueryException $e, string $field = 'form'): ?ValidationException
    {
        $state = $e->errorInfo[0] ?? null;
        if (! in_array($state, [self::REFUSED, '23514'], true)) {
            return null;
        }

        $raw = (string) ($e->errorInfo[2] ?? $e->getMessage());
        $message = preg_match('/ERROR:\s+(.+)/', $raw, $m) ? trim($m[1]) : $raw;
        // The field is on the HINT line itself; an empty HINT names none.
        $hint = preg_match('/^HINT:[ \t]+([A-Za-z0-9_.*]+)[ \t]*$/m', $raw, $h) ? $h[1] : '';

        return ValidationException::withMessages([$hint !== '' ? $hint : $field => $message]);
    }
}
