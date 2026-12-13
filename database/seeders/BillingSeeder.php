<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Phase 4 sample records: the four customer payments the Billing screens were
 * built with. Which receipts each one paid is worked out by Ledger (oldest
 * receipt first), never stored. No refunds or statement corrections yet.
 */
class BillingSeeder extends Seeder
{
    public function run(): void
    {
        $users = DB::table('users')->pluck('id', 'name');

        // [OR id, customer, paid on, time recorded, amount, method, check number, received by, notes]
        $payments = [
            [30, 2, '2026-09-05', '10:30', 2400.00, 'cash', null, 'Ana Reyes', null],
            [40, 1, '2026-11-10', '14:00', 5200.00, 'check', 'BPI 0041823', 'Store Owner', null],
            [48, 1, '2026-12-01', '10:20', 4000.00, 'check', 'BDO 0077120', 'Store Owner', 'Partial payment'],
            [52, 4, '2026-12-05', '14:40', 5000.00, 'cash', null, 'Ana Reyes', 'Paid ahead for next orders'],
        ];

        foreach ($payments as [$id, $customer, $date, $time, $amount, $method, $check, $by, $notes]) {
            DB::table('customer_payments')->insert([
                'id' => $id, 'customer_id' => $customer, 'paid_on' => $date, 'amount' => $amount, 'method' => $method,
                'reference_no' => $check, 'notes' => $notes, 'received_by' => $users[$by] ?? throw new \RuntimeException("No user named $by."),
                'recorded_at' => "$date $time",
            ]);
        }

        DatabaseSeeder::syncIdSequence('customer_payments');
    }
}
