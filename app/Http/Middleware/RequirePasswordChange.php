<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Admin\SettingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Someone signed in with a temporary password, or whose password is older than
 * Settings > Security > password expiry, must choose a new one before opening
 * any other page (they can still sign out).
 */
class RequirePasswordChange
{
    public function __construct(private SettingService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && ! $request->routeIs('account.password.*', 'logout')) {
            if ($user->must_change_password) {
                return redirect()->route('account.password.edit');
            }

            if ($days = $this->expiredAfter($user)) {
                return redirect()->route('account.password.edit')
                    ->with('warning', "Your password is more than {$days} days old. Choose a new one to continue.");
            }
        }

        return $next($request);
    }

    /**
     * The expiry in days when the user's password has passed it, otherwise null.
     */
    private function expiredAfter(User $user): ?int
    {
        $days = (int) $this->settings->value('security', 'password_expiry_days', 0);
        $changed = $user->password_changed_at ?? $user->created_at;

        return $days > 0 && $changed && $changed->lt(now()->subDays($days)) ? $days : null;
    }
}
