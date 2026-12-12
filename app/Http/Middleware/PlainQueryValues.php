<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * List filters in the URL (?q=, ?status=, ?from=, ?page=…) are plain text.
 * A crafted URL such as ?q[]=x would otherwise reach services and views as a
 * list and break the page, so list values are dropped here, once, for every
 * page. Keys in LISTS are the only ones that may carry a list (their items
 * must still be plain values).
 */
class PlainQueryValues
{
    /**
     * Query keys that are lists on purpose: ?product[]=3&product[]=4 opens a new
     * purchase order with those products (the dashboard's low-stock shortcut).
     */
    public const LISTS = ['product'];

    public function handle(Request $request, Closure $next): Response
    {
        foreach ($request->query->all() as $key => $value) {
            if (! is_array($value)) {
                continue;
            }
            if (in_array($key, self::LISTS, true)) {
                $request->query->set($key, array_values(array_filter($value, 'is_scalar')));
            } else {
                $request->query->remove($key);
            }
        }

        return $next($request);
    }
}
