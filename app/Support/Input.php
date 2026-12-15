<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/**
 * One set of rules for the contact details and codes typed into the forms
 * (suppliers, agents, customers, users, Settings > Store), so every form
 * accepts and refuses the same things with the same messages (NFR-13, NFR-15).
 *
 * Phone and TIN fields take numbers only; prepare() first drops the spaces,
 * dashes and brackets people type out of habit, then the rules check what is
 * left. A TIN is kept as 000-000-000-000; an email in lower case.
 *
 *     Input::prepare($request, phones: ['phone', 'agents.*.phone'], tins: ['tin'], emails: ['email']);
 *     $request->validate(['phone' => Input::phone(required: true), 'email' => Input::email(), ...], Input::messages());
 */
class Input
{
    /** Philippine numbers: 7-digit landline up to +63 mobile (09171234567, 0285550164, +639171234567). */
    public const PHONE = '/^\+?\d{7,13}$/';

    /** TIN: 9 digits and a 3- to 5-digit branch code, stored as 000-000-000-000. */
    public const TIN = '/^\d{3}-\d{3}-\d{3}-\d{3,5}$/';

    /** A person's name: letters, spaces, dots, commas, apostrophes and hyphens (Ma. Luisa O'Neil-Santos). */
    public const PERSON = "/^[\pL\pM .,'’-]+$/u";

    /** Invoice, check and reference numbers: letters, digits, dashes, slashes and spaces. */
    public const REFERENCE = '/^[A-Za-z0-9][A-Za-z0-9 \/#.-]*$/';

    /**
     * Cleans the typed values before validation. Keys may use * for rows
     * ("agents.*.phone").
     *
     * @param  array<int, string>  $phones
     * @param  array<int, string>  $tins
     * @param  array<int, string>  $emails
     */
    public static function prepare(Request $request, array $phones = [], array $tins = [], array $emails = []): void
    {
        $data = $request->all();
        $clean = function (array $keys, callable $fix) use (&$data) {
            foreach ($keys as $key) {
                foreach (self::paths($data, $key) as $path) {
                    $value = Arr::get($data, $path);
                    if (is_string($value)) {
                        Arr::set($data, $path, $fix(trim($value)));
                    }
                }
            }
        };

        // "0917-555 0142", "(02) 8555-0164" → digits only (a leading + stays).
        $clean($phones, fn (string $v) => $v === '' ? '' : preg_replace('/[\s().-]/', '', $v));
        // "123456789000" or "123 456 789 000" → 123-456-789-000; anything else is left for the rule to refuse.
        $clean($tins, function (string $v) {
            $digits = preg_replace('/[\s-]/', '', $v);

            return preg_match('/^\d{12,14}$/', $digits)
                ? substr($digits, 0, 3).'-'.substr($digits, 3, 3).'-'.substr($digits, 6, 3).'-'.substr($digits, 9)
                : $v;
        });
        $clean($emails, fn (string $v) => mb_strtolower($v));

        $request->replace($data);
    }

    /** @return array<int, string> */
    public static function phone(bool $required = false): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'regex:'.self::PHONE];
    }

    /** @return array<int, string> */
    public static function email(bool $required = false): array
    {
        // rfc: a real address format; filter: also needs a domain with a dot (name@shop.com).
        return [$required ? 'required' : 'nullable', 'string', 'max:120', 'email:rfc,filter'];
    }

    /** @return array<int, string> */
    public static function tin(): array
    {
        return ['nullable', 'string', 'regex:'.self::TIN];
    }

    /** @return array<int, string> */
    public static function person(bool $required = false, int $max = 80): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'max:'.$max, 'regex:'.self::PERSON];
    }

    /** A business name: anything, but with at least one letter. @return array<int, string> */
    public static function businessName(int $max = 120): array
    {
        return ['required', 'string', 'max:'.$max, 'regex:/\pL/u'];
    }

    /** @return array<int, string> */
    public static function reference(bool $required = false, int $max = 40): array
    {
        return [$required ? 'required' : 'nullable', 'string', 'max:'.$max, 'regex:'.self::REFERENCE];
    }

    /** A peso amount: up to two decimals (NFR-09). @return array<int, string> */
    public static function money(string $min = '0.01', string $max = '10000000'): array
    {
        return ['numeric', 'decimal:0,2', 'min:'.$min, 'max:'.$max];
    }

    /**
     * Messages that name the field, say what is wrong and give the format (NFR-15).
     * Keys use the field names of the forms; pass extra keys for other names.
     *
     * @param  array<int, string>  $phones
     * @param  array<int, string>  $tins
     * @param  array<int, string>  $emails
     * @param  array<int, string>  $people
     * @param  array<int, string>  $names
     * @param  array<int, string>  $references
     * @return array<string, string>
     */
    public static function messages(array $phones = ['phone'], array $tins = ['tin'], array $emails = ['email'],
        array $people = [], array $names = ['name'], array $references = []): array
    {
        $messages = [];
        foreach ($phones as $f) {
            $messages["$f.regex"] = 'Enter the :attribute using numbers only, 7 to 13 digits, e.g. 09171234567 or 0285550164.';
        }
        foreach ($tins as $f) {
            $messages["$f.regex"] = 'Enter the :attribute as 12 to 14 digits (9 digits and the branch code), e.g. 123-456-789-000.';
        }
        foreach ($emails as $f) {
            $messages["$f.email"] = 'Enter a valid :attribute, e.g. orders@supplier.com.';
        }
        foreach ($people as $f) {
            $messages["$f.regex"] = 'The :attribute can have letters, spaces, dots, commas, apostrophes and hyphens only.';
        }
        foreach ($names as $f) {
            $messages["$f.regex"] = 'The :attribute needs at least one letter.';
        }
        foreach ($references as $f) {
            $messages["$f.regex"] = 'The :attribute can have letters, numbers, dashes and slashes only.';
        }

        return $messages + [
            'decimal' => 'The :attribute can have at most 2 decimal places (centavos).',
        ];
    }

    /**
     * The dotted paths in $data that match a key with * wildcards.
     *
     * @return array<int, string>
     */
    private static function paths(array $data, string $key): array
    {
        if (! str_contains($key, '*')) {
            return Arr::has($data, $key) ? [$key] : [];
        }
        [$head, $tail] = explode('.*', $key, 2);
        $rows = Arr::get($data, $head);
        if (! is_array($rows)) {
            return [];
        }
        $paths = [];
        foreach (array_keys($rows) as $i) {
            // "agents.*.phone" → "agents.0.phone", "agents.1.phone", …
            array_push($paths, ...self::paths($data, $head.'.'.$i.$tail));
        }

        return $paths;
    }
}
