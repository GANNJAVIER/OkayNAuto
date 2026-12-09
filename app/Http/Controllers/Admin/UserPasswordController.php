<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Services\Admin\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The owner sets a temporary password for a user who forgot theirs.
 * Phase 1: validates, then answers with pending().
 */
class UserPasswordController extends Controller
{
    public function __construct(private UserService $users) {}

    public function update(Request $request, int $user): RedirectResponse
    {
        $record = $this->users->find($user) ?? abort(404, 'User not found.');

        if ($record->status === UserStatus::Inactive) {
            return back()->with('error', "Reactivate {$record->name} before resetting their password.");
        }

        $request->validate([
            'password' => ['required', 'string', 'min:'.UserService::MIN_PASSWORD_LENGTH, 'confirmed'],
            'must_change_password' => ['boolean'],
        ], [], ['password' => 'temporary password']);

        $unlocked = $record->status === UserStatus::Locked ? ' Their account is unlocked too.' : '';

        return $this->pending('admin.users.show', [$user])
            ->with('success', "Temporary password set for {$record->name}.{$unlocked} Give it to them in person.");
    }
}
