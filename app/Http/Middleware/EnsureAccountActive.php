<?php

namespace App\Http\Middleware;

use App\Enums\UserStatus;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account the owner deactivated, or that was locked, is signed out on its
 * next click, even if it was signed in on another computer.
 */
class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== UserStatus::Active) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'username' => $user->status === UserStatus::Locked
                    ? 'Your account was locked. Ask the owner to unlock it.'
                    : 'Your account was deactivated. Ask the owner if you need access.',
            ]);
        }

        return $next($request);
    }
}
