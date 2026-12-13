<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AuditEvent;
use App\Enums\SignInResult;
use App\Http\Controllers\Controller;
use App\Services\Admin\AuditLogService;
use App\Services\Admin\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Signing in and out. Every attempt is recorded (UserService::signIn), and an
 * account locks after too many wrong passwords in a row.
 */
class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request, UserService $users): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        [$result, $user] = $users->signIn($data['username'], $data['password'], $request->ip(), AuditLogService::device($request->userAgent()));

        if ($result !== SignInResult::Success) {
            return back()->withInput($request->only('username'))->withErrors(['username' => $result->message()]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return $user->must_change_password
            ? redirect()->route('account.password.edit')
            : redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request, AuditLogService $audit): RedirectResponse
    {
        if ($user = $request->user()) {
            $audit->record('Users', AuditEvent::Security, 'Signed out', $user->username);
        }

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
