<?php

namespace App\Enums;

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

    public function color(): string
    {
        return match ($this) {
            self::Success => 'success',
            self::WrongPassword => 'warning',
            self::Locked, self::Blocked => 'danger',
        };
    }
}
