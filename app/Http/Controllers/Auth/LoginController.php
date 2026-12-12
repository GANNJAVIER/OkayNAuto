<?php

namespace App\Http\Controllers\Auth;

use App\Enums\SignInResult;
use App\Http\Controllers\Controller;
use App\Services\Admin\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Frontend-first: checks the username against the sample users (any password
     * works for an active one), then goes to the dashboard. See UserService::signIn().
     */
    public function store(Request $request, UserService $users): RedirectResponse
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:50'],
            'password' => ['required', 'string', 'max:255'],
        ]);

        $result = $users->signIn($data['username'], $data['password']);
        if ($result !== SignInResult::Success) {
            return back()->withInput($request->only('username'))->withErrors(['username' => $result->message()]);
        }

        return redirect()->route('dashboard');
    }

    public function destroy(): RedirectResponse
    {
        return redirect()->route('login');
    }
}
