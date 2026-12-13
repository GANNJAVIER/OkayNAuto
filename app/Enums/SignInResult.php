<?php

namespace App\Enums;

use App\Services\Admin\UserService;

/**
 * Outcome of one sign-in attempt, shown in a user's sign-in history.
 */
enum SignInResult: string
{
    case Success = 'success';
    case WrongPassword = 'wrong_password';
    case Locked = 'locked';
    case Blocked = 'blocked';

    public function label(): string
    {
        return match ($this) {
            self::Success => 'Signed in',
            self::WrongPassword => 'Wrong password',
            self::Locked => 'Account locked',
            self::Blocked => 'Blocked (inactive)',
        };
    }

    /**
     * What the sign-in page tells the person. A wrong username and a wrong
     * password get the same words, so the page never confirms that a username exists.
     */
    public function message(): ?string
    {
        return match ($this) {
            self::Success => null,
            self::WrongPassword => 'Wrong username or password. Check both and try again.',
            self::Locked => 'This account is locked after '.app(UserService::class)->maxFailedAttempts()
                .' failed sign-ins in a row. Ask the owner to unlock it.',
            self::Blocked => 'This account has been deactivated. Ask the owner to reactivate it.',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Success => 'success',
            self::WrongPassword => 'warning',
            self::Locked, self::Blocked => 'danger',
        };
    }
}
