<?php

namespace App\Support;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Splits a list into pages for <x-pagination>. The page comes from ?page=,
 * and the links keep every other filter in the URL, so changing page never
 * clears the search. A page past the end shows the last page.
 *
 * Services that return whole Collections are paged here in PHP; the biggest
 * table (sales) is paged in the database instead (SaleService::page()).
 *
 * A page with more than one list gives each its own $pageName (?payments=2,
 * ?receipts=3), so turning one list's page keeps the others where they are,
 * and a $fragment (the id of the list's card), so the browser goes back to it.
 */
class Pages
{
    public static function of(Collection $items, ?int $perPage = null, string $pageName = 'page', ?string $fragment = null): LengthAwarePaginator
    {
        $perPage ??= (int) config('okaynauto.per_page');
        $lastPage = max(1, (int) ceil($items->count() / $perPage));
        $page = min(max(1, (int) request()->query($pageName, 1)), $lastPage);

        $paginator = (new LengthAwarePaginator(
            $items->forPage($page, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => request()->url(), 'pageName' => $pageName],
        ))->withQueryString();

        return $fragment === null ? $paginator : $paginator->fragment($fragment);
    }
}
