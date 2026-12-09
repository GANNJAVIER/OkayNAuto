<?php

namespace App\Enums;

/**
 * Result of a database backup. Only completed backups can be downloaded or restored.
 */
enum BackupStatus: string
{
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function color(): string
    {
        return $this === self::Completed ? 'success' : 'danger';
    }
}
