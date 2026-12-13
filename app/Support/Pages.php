<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Splits a list into pages for <x-pagination>. The page comes from ?page=,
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
        $perPage ??= (int) config('okaynauto.per_page');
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
}
