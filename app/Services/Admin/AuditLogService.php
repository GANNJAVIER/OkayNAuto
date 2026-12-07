<?php

namespace App\Services\Admin;

use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Audit trail. Every change, cancellation and approval is recorded with user,
 * timestamp and reason. Completed transactions are never permanently deleted.
 */
class AuditLogService
{
    public function all(): Collection
    {
        return SampleData::collect([
            ['timestamp' => '2026-12-07 09:15', 'user' => 'Store Owner', 'action' => 'Approved', 'subject' => 'Supplier return SRT-0004', 'reason' => 'Incorrect item delivered'],
            ['timestamp' => '2026-12-06 16:02', 'user' => 'Family Member 1', 'action' => 'Cancelled', 'subject' => 'Sale SR-0138', 'reason' => 'Customer changed order'],
            ['timestamp' => '2026-12-05 17:31', 'user' => 'Store Owner', 'action' => 'Adjusted', 'subject' => 'Stock: Brake Pads (Front)', 'reason' => 'Physical count CNT-0008 variance'],
            ['timestamp' => '2026-12-05 10:44', 'user' => 'Store Owner', 'action' => 'Updated', 'subject' => 'Price: Engine Oil 10W-40 (1L)', 'reason' => 'New supplier cost'],
        ]);
    }
}
