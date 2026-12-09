<?php

namespace App\Enums;

enum BackupType: string
{
    case Automatic = 'automatic';
    case Manual = 'manual';
    case BeforeRestore = 'before_restore';

    public function label(): string
    {
        return match ($this) {
            self::Automatic => 'Automatic',
            self::Manual => 'Manual',
            self::BeforeRestore => 'Safety copy',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Automatic => 'light',
            self::Manual => 'primary',
            self::BeforeRestore => 'warning',
        };
    }
}
