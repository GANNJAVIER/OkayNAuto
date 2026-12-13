<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Admin\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

/**
 * A user changes their own password. Someone signed in with a temporary
 * password (set by the owner) is sent here first and can't open other pages
 * until they choose their own (App\Http\Middleware\RequirePasswordChange).
 */
class PasswordController extends Controller
{
    public function edit(Request $request, UserService $users): View
    {
        return view('auth.password', [
            'mustChange' => $request->user()->must_change_password,
            'minLength' => $users->minPasswordLength(),
        ]);
    }

    public function update(Request $request, UserService $users): RedirectResponse
    {
        $user = $request->user();

        $request->validate([
            'current_password' => ['required', 'string', function ($attribute, $value, $fail) use ($user) {
                if (! Hash::check($value, $user->password)) {
                    $fail('This is not your current password.');
                }
            }],
            'password' => ['required', 'string', 'min:'.$users->minPasswordLength(), 'confirmed', 'different:current_password'],
        ], [
            'password.different' => 'Choose a password different from the current one.',
        ], ['password' => 'new password']);

        $users->changeOwnPassword($user, $request->input('password'));
        $request->session()->regenerate();

        return redirect()->route('dashboard')->with('success', 'Your password has been changed.');
    }
}
