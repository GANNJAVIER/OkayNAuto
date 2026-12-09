<?php

namespace App\Enums;

/**
 * How much of one permission a role has.
 * "Approval" means the role can start the action, but the owner must approve it.
 */
enum PermissionLevel: string
{
    case Allowed = 'allowed';
    case Approval = 'approval';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Allowed => 'Allowed',
            self::Approval => 'Owner approval',
            self::None => 'No access',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Allowed => 'success',
            self::Approval => 'warning',
            self::None => 'secondary',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Allowed => 'check-circle-fill',
            self::Approval => 'hourglass-split',
            self::None => 'dash-circle',
        };
    }
}
