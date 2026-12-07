<?php

namespace App\Services\Admin;

use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Local PostgreSQL backup and restoration. Frequency, storage location and
 * the restoration procedure are pending client decisions.
 */
class BackupService
{
    public function all(): Collection
    {
        return SampleData::collect([
            ['file' => 'okaynauto_2026-12-06_2100.sql.gz', 'created_at' => '2026-12-06 21:00', 'size' => '4.2 MB', 'created_by' => 'Scheduled'],
            ['file' => 'okaynauto_2026-12-05_2100.sql.gz', 'created_at' => '2026-12-05 21:00', 'size' => '4.1 MB', 'created_by' => 'Scheduled'],
            ['file' => 'okaynauto_2026-12-01_0915.sql.gz', 'created_at' => '2026-12-01 09:15', 'size' => '3.9 MB', 'created_by' => 'Store Owner'],
        ]);
    }
}
