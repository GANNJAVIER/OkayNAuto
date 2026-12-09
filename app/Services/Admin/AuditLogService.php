<?php

namespace App\Services\Admin;

use App\Enums\AuditEvent;
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * System Administration > Audit Trail: who did what, when, and what changed.
 * Entries are written by every module and are read-only: never edited or deleted.
 *
 * Frontend-first: sample data shaped like future Eloquent results
 * (an audit_logs table with a JSON "changes" column).
 */
class AuditLogService
{
    public function __construct(private UserService $users) {}

    /**
     * Entries newest first, optionally filtered.
     *
     * @param  array{q?: ?string, user?: ?string, module?: ?string, event?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function entries(array $filters = []): Collection
    {
        $q = mb_strtolower(trim($filters['q'] ?? ''));

        return $this->all()
            ->when($q !== '', fn ($rows) => $rows->filter(fn ($row) => str_contains(
                mb_strtolower("{$row->action} {$row->reference} {$row->user} {$row->description}"), $q,
            )))
            ->when($filters['user'] ?? null, fn ($rows, $user) => $rows->filter(
                fn ($row) => $user === 'system' ? $row->user_id === null : $row->user_id === (int) $user,
            ))
            ->when($filters['module'] ?? null, fn ($rows, $module) => $rows->where('module', $module))
            ->when($filters['event'] ?? null, fn ($rows, $event) => $rows->where('event', AuditEvent::tryFrom($event)))
            ->when($filters['from'] ?? null, fn ($rows, $from) => $rows->filter(fn ($row) => substr($row->at, 0, 10) >= $from))
            ->when($filters['to'] ?? null, fn ($rows, $to) => $rows->filter(fn ($row) => substr($row->at, 0, 10) <= $to))
            ->values();
    }

    /**
     * One entry with the entries before and after it and others for the same reference.
     */
    public function find(int $id): ?object
    {
        $all = $this->all();
        $index = $all->search(fn ($row) => $row->id === $id);

        if ($index === false) {
            return null;
        }

        $entry = $all[$index];
        $entry->newer_id = $index > 0 ? $all[$index - 1]->id : null;
        $entry->older_id = $all[$index + 1]->id ?? null;
        $entry->related = $entry->reference
            ? $all->filter(fn ($row) => $row->reference === $entry->reference && $row->id !== $id)->values()
            : collect();

        return $entry;
    }

    /**
     * Totals for the summary cards: today, and the 7 days up to today.
     *
     * @return array<string, int>
     */
    public function summary(): array
    {
        $all = $this->all();
        $today = SampleData::TODAY;
        $weekStart = Carbon::parse($today)->subDays(6)->toDateString();
        $week = $all->filter(fn ($row) => substr($row->at, 0, 10) >= $weekStart);

        return [
            'today' => $all->filter(fn ($row) => str_starts_with($row->at, $today))->count(),
            'week' => $week->count(),
            'voids' => $week->whereIn('event', [AuditEvent::Voided, AuditEvent::Rejected])->count(),
            'security' => $week->where('event', AuditEvent::Security)->count(),
            'approvals' => $week->where('event', AuditEvent::Approved)->count(),
        ];
    }

    /**
     * @return array<int, string>
     */
    public function modules(): array
    {
        return $this->all()->pluck('module')->unique()->sort()->values()->all();
    }

    /**
     * @return array<string, string> filter value => name ("system" for automatic entries)
     */
    public function userOptions(): array
    {
        return $this->users->users()->pluck('name', 'id')->all() + ['system' => 'System (automatic)'];
    }

    private function all(): Collection
    {
        $users = $this->users->users()->keyBy('id');

        return SampleData::collect($this->rows())
            ->map(function (object $row) use ($users) {
                $user = $row->user_id ? $users[$row->user_id] : null;
                $row->user = $user?->name ?? 'System';
                $row->role = $user?->role;
                $row->initials = $user?->initials ?? 'SY';
                $row->changes ??= collect();

                return $row;
            })
            ->sortByDesc('at')
            ->values();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function rows(): array
    {
        $front = ['ip' => '192.168.1.11', 'device' => 'Front counter PC'];
        $back = ['ip' => '192.168.1.20', 'device' => 'Back office PC'];
        $server = ['ip' => '127.0.0.1', 'device' => 'Store server'];
        $change = fn (string $field, ?string $old, ?string $new) => ['field' => $field, 'old' => $old, 'new' => $new];

        return array_map(fn (array $row) => $row + ['reason' => null, 'description' => null, 'reference' => null], [
            ['id' => 1, 'at' => '2026-11-30 18:30', 'user_id' => 1, 'module' => 'Settings', 'event' => AuditEvent::Updated,
                'action' => 'Changed security settings', 'reference' => 'Security', ...$back,
                'changes' => [$change('Lock account after failed sign-ins', '3', '5'), $change('Session timeout', '15 minutes', '30 minutes')]],
            ['id' => 2, 'at' => '2026-11-30 18:40', 'user_id' => 1, 'module' => 'Backups', 'event' => AuditEvent::System,
                'action' => 'Restored database', 'reference' => 'backup-20261129-1900.dump', ...$back,
                'description' => 'Safety copy backup-20261130-1840.dump made first.', 'reason' => 'Undo a price import with wrong costs.'],
            ['id' => 3, 'at' => '2026-11-30 19:00', 'user_id' => 1, 'module' => 'Backups', 'event' => AuditEvent::System,
                'action' => 'Manual backup failed', 'reference' => 'backup-20261130-1900.dump', ...$back,
                'description' => 'Not enough disk space (needs 45 MB, 12 MB free).'],
            ['id' => 4, 'at' => '2026-12-01 08:45', 'user_id' => 4, 'module' => 'Billing', 'event' => AuditEvent::Created,
                'action' => 'Prepared month-end statements', 'reference' => 'November 2026', ...$back,
                'description' => '5 final statements of account.'],
            ['id' => 5, 'at' => '2026-12-01 19:00', 'user_id' => null, 'module' => 'Backups', 'event' => AuditEvent::System,
                'action' => 'Automatic backup', 'reference' => 'backup-20261201-1900.dump', ...$server, 'description' => '44.3 MB'],
            ['id' => 6, 'at' => '2026-12-02 09:00', 'user_id' => 1, 'module' => 'Inventory', 'event' => AuditEvent::Updated,
                'action' => 'Updated product cost', 'reference' => 'FLT-OIL-01', ...$back, 'description' => 'Oil Filter',
                'changes' => [$change('Cost', '₱171.00', '₱180.00'), $change('Selling price', '₱220.00', '₱235.00')],
                'reason' => 'New supplier price list.'],
            ['id' => 7, 'at' => '2026-12-03 15:05', 'user_id' => 1, 'module' => 'Suppliers', 'event' => AuditEvent::Created,
                'action' => 'Recorded supplier payment', 'reference' => 'PAY-0040', ...$back,
                'description' => '₱5,000.00 by check (MBTC 0045821) for INV-C-3391, Southpoint Motorworks Supply.'],
            ['id' => 8, 'at' => '2026-12-03 17:30', 'user_id' => 4, 'module' => 'Inventory', 'event' => AuditEvent::Updated,
                'action' => 'Stock adjustment', 'reference' => 'ADJ-0009', ...$back, 'description' => 'Oil Filter',
                'changes' => [$change('On hand', '5', '4')], 'reason' => 'Damaged in storage.'],
            ['id' => 9, 'at' => '2026-12-03 19:00', 'user_id' => null, 'module' => 'Backups', 'event' => AuditEvent::System,
                'action' => 'Automatic backup failed', 'reference' => 'backup-20261203-1900.dump', ...$server,
                'description' => 'Backup drive D: was not connected.'],
            ['id' => 10, 'at' => '2026-12-04 10:05', 'user_id' => 4, 'module' => 'Billing', 'event' => AuditEvent::Updated,
                'action' => 'Requested SOA correction', 'reference' => 'SOA-002-20261130', ...$back,
                'description' => 'Waiting for owner approval.', 'reason' => 'Payment OR-0040 was applied to the wrong month.'],
            ['id' => 11, 'at' => '2026-12-04 11:30', 'user_id' => 1, 'module' => 'Suppliers', 'event' => AuditEvent::Voided,
                'action' => 'Voided supplier payment', 'reference' => 'PAY-0039', ...$back,
                'description' => '₱5,000.00 bank transfer for INV-B-8790, Bayview Auto Parts Distributor.',
                'changes' => [$change('Status', 'Posted', 'Voided'), $change('INV-B-8790 balance', '₱7,300.00', '₱12,300.00')],
                'reason' => 'Recorded against the wrong invoice.'],
            ['id' => 12, 'at' => '2026-12-05 08:25', 'user_id' => 3, 'module' => 'Sales', 'event' => AuditEvent::Voided,
                'action' => 'Cancelled sale before payment', 'reference' => 'SR-0139', ...$front,
                'description' => '₱345.00', 'reason' => 'Customer left without paying.'],
            ['id' => 13, 'at' => '2026-12-05 14:40', 'user_id' => 4, 'module' => 'Billing', 'event' => AuditEvent::Created,
                'action' => 'Recorded customer payment', 'reference' => 'OR-0048', ...$back, 'description' => '₱2,000.00 cash.'],
            ['id' => 14, 'at' => '2026-12-05 16:10', 'user_id' => 1, 'module' => 'Backups', 'event' => AuditEvent::System,
                'action' => 'Manual backup', 'reference' => 'backup-20261205-1610.dump', ...$back,
                'description' => '45.7 MB', 'reason' => 'Before adding new user accounts.'],
            ['id' => 15, 'at' => '2026-12-05 16:20', 'user_id' => 1, 'module' => 'Users', 'event' => AuditEvent::Created,
                'action' => 'Created user account', 'reference' => 'ramil', ...$back, 'description' => 'Ramil Ocampo',
                'changes' => [$change('Role', null, 'Inventory / Billing'), $change('Must change password', null, 'Yes')]],
            ['id' => 16, 'at' => '2026-12-06 10:10', 'user_id' => 2, 'module' => 'Sales', 'event' => AuditEvent::Created,
                'action' => 'Cash sale with discount', 'reference' => 'SR-0144', ...$front,
                'description' => '₱2,150.00 after a ₱120.00 discount. Waiting for owner approval.'],
            ['id' => 17, 'at' => '2026-12-06 13:20', 'user_id' => 7, 'module' => 'Sales', 'event' => AuditEvent::System,
                'action' => 'Receipt reprint failed', 'reference' => 'SR-0141', ...$front, 'description' => 'Printer error: out of paper.'],
            ['id' => 18, 'at' => '2026-12-06 14:05', 'user_id' => 2, 'module' => 'Sales', 'event' => AuditEvent::Updated,
                'action' => 'Requested void', 'reference' => 'SR-0145', ...$front,
                'description' => '₱620.00', 'reason' => 'Customer changed their mind.'],
            ['id' => 19, 'at' => '2026-12-06 15:00', 'user_id' => 4, 'module' => 'Inventory', 'event' => AuditEvent::Created,
                'action' => 'Started physical count', 'reference' => 'PC-0013', ...$back],
            ['id' => 20, 'at' => '2026-12-06 16:20', 'user_id' => 2, 'module' => 'Sales', 'event' => AuditEvent::Created,
                'action' => 'Return', 'reference' => 'RT-0012', ...$front, 'description' => '₱450.00 refunded in cash.', 'reason' => 'Wrong size wiper blade.'],
            ['id' => 21, 'at' => '2026-12-06 17:44', 'user_id' => 3, 'module' => 'Users', 'event' => AuditEvent::Security,
                'action' => 'Account locked', 'reference' => 'joel', ...$front, 'description' => '5 wrong passwords in a row.'],
            ['id' => 22, 'at' => '2026-12-06 18:10', 'user_id' => 1, 'module' => 'Sales', 'event' => AuditEvent::Rejected,
                'action' => 'Rejected void request', 'reference' => 'SR-0145', ...$back,
                'reason' => 'Sale was correct. Process it as a return instead.'],
            ['id' => 23, 'at' => '2026-12-06 19:00', 'user_id' => null, 'module' => 'Backups', 'event' => AuditEvent::System,
                'action' => 'Automatic backup', 'reference' => 'backup-20261206-1900.dump', ...$server, 'description' => '46.2 MB'],
            ['id' => 24, 'at' => '2026-12-07 07:45', 'user_id' => 1, 'module' => 'Users', 'event' => AuditEvent::Security,
                'action' => 'Signed in', 'reference' => 'owner', ...$back],
            ['id' => 25, 'at' => '2026-12-07 07:52', 'user_id' => 1, 'module' => 'Billing', 'event' => AuditEvent::Approved,
                'action' => 'Allowed one credit sale on hold', 'reference' => 'Rizal Trucking', ...$back,
                'reason' => 'Customer promised to pay on Dec 10.'],
            ['id' => 26, 'at' => '2026-12-07 08:15', 'user_id' => 2, 'module' => 'Sales', 'event' => AuditEvent::Created,
                'action' => 'Cash sale', 'reference' => 'SR-0148', ...$front, 'description' => '₱1,250.00'],
            ['id' => 27, 'at' => '2026-12-07 08:40', 'user_id' => 2, 'module' => 'Sales', 'event' => AuditEvent::Created,
                'action' => 'Credit sale', 'reference' => 'SR-0149', ...$front,
                'description' => '₱3,480.00 charged to Rizal Trucking (owner exception).'],
            ['id' => 28, 'at' => '2026-12-06 11:30', 'user_id' => 4, 'module' => 'Purchasing', 'event' => AuditEvent::Created,
                'action' => 'Received delivery', 'reference' => 'DR-0031', ...$back,
                'description' => '28 items accepted from Bayview Auto Parts Distributor.'],
        ]);
    }
}
