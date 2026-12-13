<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Someone signed in with a temporary password must choose their own before
 * opening any other page (they can still sign out).
 */
class RequirePasswordChange
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->must_change_password && ! $request->routeIs('account.password.*', 'logout')) {
            return redirect()->route('account.password.edit');
        }

        return $next($request);
    }
}
