<?php

namespace Database\Seeders;

use App\Enums\AuditEvent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The sample audit trail (Nov 30 – Dec 7, 2026): 36 entries from every module.
 * Written straight into the table; the app itself only adds entries through
 * AuditLogService::record().
 */
class AuditLogSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->rows() as $row) {
            $row['event'] = $row['event']->value;
            $row['changes'] = isset($row['changes']) ? json_encode($row['changes']) : null;
            DB::table('audit_logs')->insert($row);
        }
        DatabaseSeeder::syncIdSequence('audit_logs');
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
                'description' => '4 final statements of account.'],
            ['id' => 5, 'at' => '2026-12-01 19:00', 'user_id' => null, 'module' => 'Backups', 'event' => AuditEvent::System,
                'action' => 'Automatic backup', 'reference' => 'backup-20261201-1900.dump', ...$server, 'description' => '44.3 MB'],
            ['id' => 6, 'at' => '2026-12-06 11:35', 'user_id' => 4, 'module' => 'Inventory', 'event' => AuditEvent::Updated,
                'action' => 'Updated product cost', 'reference' => 'FLT-OIL-01', ...$back, 'description' => 'Oil Filter',
                'changes' => [$change('Cost', '₱171.00', '₱180.00'), $change('Selling price', '₱220.00', '₱235.00')],
                'reason' => 'New cost on delivery DR-0031.'],
            ['id' => 7, 'at' => '2026-12-03 15:05', 'user_id' => 1, 'module' => 'Suppliers', 'event' => AuditEvent::Created,
                'action' => 'Recorded supplier payment', 'reference' => 'PAY-0040', ...$back,
                'description' => '₱5,000.00 by check (MBTC 0045821) for INV-C-3391, Southpoint Motorworks Supply.'],
            ['id' => 8, 'at' => '2026-12-07 08:25', 'user_id' => 1, 'module' => 'Inventory', 'event' => AuditEvent::Updated,
                'action' => 'Stock adjustment', 'reference' => 'ADJ-0009', ...$back, 'description' => 'Battery NS40 Maintenance-Free',
                'changes' => [$change('On hand', '7', '6')], 'reason' => 'Damaged in storage: cracked casing.'],
            ['id' => 9, 'at' => '2026-12-03 19:00', 'user_id' => null, 'module' => 'Backups', 'event' => AuditEvent::System,
                'action' => 'Automatic backup failed', 'reference' => 'backup-20261203-1900.dump', ...$server,
                'description' => 'Backup drive D: was not connected.'],
            ['id' => 10, 'at' => '2026-12-04 10:05', 'user_id' => 4, 'module' => 'Billing', 'event' => AuditEvent::Updated,
                'action' => 'Printed statement of account', 'reference' => 'SOA-002-20261130', ...$back,
                'description' => 'Rizal Trucking, September – November 2026 (includes overdue months). For hand-over in person.'],
            ['id' => 11, 'at' => '2026-12-04 11:30', 'user_id' => 1, 'module' => 'Suppliers', 'event' => AuditEvent::Voided,
                'action' => 'Voided supplier payment', 'reference' => 'PAY-0039', ...$back,
                'description' => '₱5,000.00 check for INV-B-8790, Bayview Auto Parts Distributor.',
                'changes' => [$change('Status', 'Posted', 'Voided'), $change('INV-B-8790 balance', '₱7,300.00', '₱12,300.00')],
                'reason' => 'Recorded against the wrong invoice.'],
            ['id' => 12, 'at' => '2026-12-05 08:25', 'user_id' => 1, 'module' => 'Sales', 'event' => AuditEvent::Voided,
                'action' => 'Approved sale cancellation', 'reference' => 'SR-0152', ...$front,
                'description' => '₱345.00 cash sale. Requested by Joel Bautista at 8:22 AM.', 'reason' => 'Customer left without paying.',
                'changes' => [$change('Status', 'Cancellation requested', 'Cancelled')]],
            ['id' => 13, 'at' => '2026-12-05 14:40', 'user_id' => 4, 'module' => 'Billing', 'event' => AuditEvent::Created,
                'action' => 'Recorded customer payment', 'reference' => 'OR-0052', ...$back,
                'description' => '₱5,000.00 cash from Santos Auto Repair.', 'reason' => 'Paid ahead for next orders.'],
            ['id' => 14, 'at' => '2026-12-05 16:10', 'user_id' => 1, 'module' => 'Backups', 'event' => AuditEvent::System,
                'action' => 'Manual backup', 'reference' => 'backup-20261205-1610.dump', ...$back,
                'description' => '45.7 MB', 'reason' => 'Before adding new user accounts.'],
            ['id' => 15, 'at' => '2026-12-05 16:20', 'user_id' => 1, 'module' => 'Users', 'event' => AuditEvent::Created,
                'action' => 'Created user account', 'reference' => 'ramil', ...$back, 'description' => 'Ramil Ocampo',
                'changes' => [$change('Role', null, 'Inventory / Billing'), $change('Must change password', null, 'Yes')]],
            ['id' => 16, 'at' => '2026-12-05 10:45', 'user_id' => 3, 'module' => 'Sales', 'event' => AuditEvent::Created,
                'action' => 'Cash sale with pending items', 'reference' => 'SR-0154', ...$front,
                'description' => '₱5,000.00 from Santos Auto Repair. 2 of 4 Brake Pads (Front) released, 2 pending until stock arrives.'],
            ['id' => 17, 'at' => '2026-12-06 11:40', 'user_id' => 7, 'module' => 'Sales', 'event' => AuditEvent::System,
                'action' => 'Receipt reprint failed', 'reference' => 'SR-0159', ...$front, 'description' => 'Printer error: out of paper.'],
            ['id' => 18, 'at' => '2026-12-06 10:05', 'user_id' => 2, 'module' => 'Sales', 'event' => AuditEvent::Updated,
                'action' => 'Requested sale cancellation', 'reference' => 'SR-0146', ...$front,
                'description' => '₱720.00 cash sale. Waiting for owner approval.', 'reason' => 'Customer brought one air filter back.'],
            ['id' => 19, 'at' => '2026-12-07 08:40', 'user_id' => 4, 'module' => 'Inventory', 'event' => AuditEvent::Created,
                'action' => 'Started physical count', 'reference' => 'PC-0013', ...$back, 'description' => 'Batteries, Bulbs'],
            ['id' => 20, 'at' => '2026-12-06 10:20', 'user_id' => 2, 'module' => 'Sales', 'event' => AuditEvent::Created,
                'action' => 'Return', 'reference' => 'RT-0012', ...$front,
                'description' => '1 Air Filter from SR-0146. ₱360.00 refunded in cash. Sellable: back to stock.', 'reason' => "Wrong model for the customer's car. Box unopened."],
            ['id' => 21, 'at' => '2026-12-06 17:44', 'user_id' => 3, 'module' => 'Users', 'event' => AuditEvent::Security,
                'action' => 'Account locked', 'reference' => 'joel', ...$front, 'description' => '5 wrong passwords in a row.'],
            ['id' => 22, 'at' => '2026-12-06 10:12', 'user_id' => 1, 'module' => 'Sales', 'event' => AuditEvent::Rejected,
                'action' => 'Rejected sale cancellation', 'reference' => 'SR-0146', ...$back,
                'description' => 'Requested by Maricel Dela Cruz at 10:05 AM.', 'reason' => 'Sale was correct. Process it as a return instead.'],
            ['id' => 23, 'at' => '2026-12-06 19:00', 'user_id' => null, 'module' => 'Backups', 'event' => AuditEvent::System,
                'action' => 'Automatic backup', 'reference' => 'backup-20261206-1900.dump', ...$server, 'description' => '46.2 MB'],
            ['id' => 24, 'at' => '2026-12-07 07:45', 'user_id' => 1, 'module' => 'Users', 'event' => AuditEvent::Security,
                'action' => 'Signed in', 'reference' => 'owner', ...$back],
            ['id' => 25, 'at' => '2026-12-07 09:58', 'user_id' => 1, 'module' => 'Sales', 'event' => AuditEvent::Approved,
                'action' => 'Approved discount', 'reference' => 'SR-0163', ...$front,
                'description' => '₱5.00 off a ₱765.00 credit sale to Garcia Hardware (Maricel Dela Cruz).', 'reason' => 'Rounded down to ₱760'],
            ['id' => 26, 'at' => '2026-12-07 14:40', 'user_id' => 2, 'module' => 'Sales', 'event' => AuditEvent::Created,
                'action' => 'Cash sale with pending items', 'reference' => 'SR-0167', ...$front,
                'description' => '₱1,315.00. 2 Wiper Blade 22" pending: out of stock.'],
            ['id' => 27, 'at' => '2026-12-07 14:05', 'user_id' => 2, 'module' => 'Sales', 'event' => AuditEvent::Created,
                'action' => 'Credit sale', 'reference' => 'SR-0166', ...$front,
                'description' => '₱2,700.00 charged to ABC Company.'],
            ['id' => 28, 'at' => '2026-12-06 11:30', 'user_id' => 4, 'module' => 'Purchasing', 'event' => AuditEvent::Created,
                'action' => 'Received delivery', 'reference' => 'DR-0031', ...$back,
                'description' => '28 items accepted from Bayview Auto Parts Distributor.'],
            ['id' => 29, 'at' => '2026-12-07 12:05', 'user_id' => 2, 'module' => 'Sales', 'event' => AuditEvent::Updated,
                'action' => 'Requested sale cancellation', 'reference' => 'SR-0165', ...$front,
                'description' => '₱420.00 cash sale. Waiting for owner approval.', 'reason' => 'Customer changed their mind before leaving the counter.'],
            ['id' => 30, 'at' => '2026-12-07 13:30', 'user_id' => 2, 'module' => 'Sales', 'event' => AuditEvent::Created,
                'action' => 'Exchange', 'reference' => 'RT-0013', ...$front,
                'description' => '1 Engine Oil 10W-40 (1L) from SR-0159 swapped for a new bottle. Damaged: set aside.', 'reason' => 'Bottle was leaking.'],
            ['id' => 31, 'at' => '2026-12-01 10:20', 'user_id' => 1, 'module' => 'Billing', 'event' => AuditEvent::Created,
                'action' => 'Recorded customer payment', 'reference' => 'OR-0048', ...$back,
                'description' => '₱4,000.00 check (BDO 0077120) from ABC Company.', 'reason' => 'Partial payment.'],
            ['id' => 32, 'at' => '2026-12-03 10:40', 'user_id' => 1, 'module' => 'Purchasing', 'event' => AuditEvent::Voided,
                'action' => 'Cancelled purchase order', 'reference' => 'PO-0059', ...$back,
                'description' => '24 Engine Oil 10W-40 (1L) from Northstar Lubricants Trading. Nothing was delivered.',
                'changes' => [$change('Status', 'Awaiting delivery', 'Cancelled')], 'reason' => 'Northstar has no engine oil until January.'],
            ['id' => 33, 'at' => '2026-12-05 14:10', 'user_id' => 4, 'module' => 'Purchasing', 'event' => AuditEvent::Created,
                'action' => 'Received delivery', 'reference' => 'DR-0030', ...$back,
                'description' => '12 items accepted, 1 rejected (damaged) from Northstar Lubricants Trading.'],
            ['id' => 34, 'at' => '2026-12-04 14:00', 'user_id' => 4, 'module' => 'Purchasing', 'event' => AuditEvent::Created,
                'action' => 'Returned to supplier', 'reference' => 'SRN-0004', ...$back,
                'description' => '1 Brake Pads (Front) from DR-0029, Southpoint Motorworks Supply. Waiting for a replacement.',
                'reason' => 'Wrong size delivered.'],
            ['id' => 35, 'at' => '2026-12-07 10:15', 'user_id' => 1, 'module' => 'Purchasing', 'event' => AuditEvent::Created,
                'action' => 'Created purchase order', 'reference' => 'PO-0062', ...$back,
                'description' => '14 items, ₱7,000.00 from Bayview Auto Parts Distributor. Expected Dec 10.'],
            ['id' => 36, 'at' => '2026-12-06 17:10', 'user_id' => 1, 'module' => 'Inventory', 'event' => AuditEvent::Updated,
                'action' => 'Stock adjustment', 'reference' => 'ADJ-0008', ...$back, 'description' => 'Wiper Blade 22"',
                'changes' => [$change('On hand', '1', '0')], 'reason' => 'Display unit torn: written off.'],
        ]);
    }
}
