<?php

namespace App\Enums;

/**
 * User account status. Users are never deleted: an inactive account keeps
 * its sales, payments and audit trail entries but cannot sign in.
 * An account is locked after too many failed sign-ins until the owner unlocks it.
 */
enum UserStatus: string
{
    case Active = 'active';
    case Locked = 'locked';
    case Inactive = 'inactive';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Locked => 'warning',
            self::Inactive => 'secondary',
        };
    }

    public function canSignIn(): bool
    {
        return $this === self::Active;
    }
}
