<?php

namespace App\Http\Middleware;

use App\Support\StoreHours;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses to record a transaction (sale, return, purchase order, delivery,
 * supplier return) while the shop is closed. See App\Support\StoreHours.
 */
class EnsureStoreOpen
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('okaynauto.store_hours.enforced') && ! StoreHours::isOpen()) {
            return back()->withInput()->with('error', StoreHours::closedMessage());
        }

        return $next($request);
    }
}
