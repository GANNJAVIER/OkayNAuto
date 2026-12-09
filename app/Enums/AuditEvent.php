<?php

namespace App\Enums;

/**
 * Kind of audit trail entry. Entries are written by the system and are
 * never edited or deleted.
 */
enum AuditEvent: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Voided = 'voided';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Security = 'security';
    case System = 'system';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Created, self::Approved => 'success',
            self::Updated => 'info',
            self::Voided => 'danger',
            self::Rejected, self::Security => 'warning',
            self::System => 'secondary',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Created => 'plus-circle',
            self::Updated => 'pencil',
            self::Voided => 'x-octagon',
            self::Approved => 'check2-circle',
            self::Rejected => 'slash-circle',
            self::Security => 'shield-lock',
            self::System => 'gear',
        };
    }
}
