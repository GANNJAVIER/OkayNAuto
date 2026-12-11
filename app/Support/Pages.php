<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Splits a list into pages for <x-pagination>. The page comes from ?page=
 * (?print=1: every row on one page, for printing),
 * and the links keep every other filter in the URL, so changing page never
 * clears the search. A page past the end shows the last page.
 *
 * Frontend-first: services return whole Collections, so this pages them in
 * PHP. In the backend phase, call ->paginate(config('okaynauto.per_page'))
 * ->withQueryString() on the query instead; the views stay the same.
 */
class Pages
{
    public static function of(Collection $items, ?int $perPage = null): LengthAwarePaginator
    {
        // ?print=1 (the list's Print button) puts every row on one page, so
        // the printout is the whole list, not the 15 rows on screen.
        $perPage = self::printing() ? max(1, $items->count()) : ($perPage ?? (int) config('okaynauto.per_page'));
        $lastPage = max(1, (int) ceil($items->count() / $perPage));
        $page = min(max(1, (int) request()->query('page', 1)), $lastPage);

        return (new LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => request()->url()],
        ))->withQueryString();
    }

    /**
     * True when the list was opened by its Print button (?print=1).
     */
    public static function printing(): bool
    {
        return request()->query('print') === '1';
    }

    /**
     * Where a paged list's Print button goes: the same filters, every row,
     * and js/components/print-on-load.js opens the print dialog.
     */
    public static function printUrl(): string
    {
        return request()->fullUrlWithQuery(['print' => '1', 'page' => null]);
    }
}
