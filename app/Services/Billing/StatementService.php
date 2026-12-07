<?php

namespace App\Services\Billing;

use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Monthly Statements of Account (SOA).
 *
 * Rules: cutoff on the last day of each month; payment due 7–15 days later.
 * An early (partial / as-of) SOA does not close the month. Only the owner may
 * correct an issued SOA, and every correction is recorded in the audit trail.
 */
class StatementService
{
    public function all(): Collection
    {
        return SampleData::collect([
            ['id' => 12, 'reference' => 'SOA-2026-12-001', 'customer' => 'ABC Company', 'period' => 'Dec 1–31, 2026', 'type' => 'Final', 'issued_at' => '2027-01-01', 'due_date' => '2027-01-15', 'total_due' => 15000.00, 'status' => 'Issued'],
            ['id' => 11, 'reference' => 'SOA-2026-12-002', 'customer' => 'Rizal Trucking', 'period' => 'Dec 1–15, 2026', 'type' => 'As-of', 'issued_at' => '2026-12-15', 'due_date' => null, 'total_due' => 22350.00, 'status' => 'Draft'],
            ['id' => 10, 'reference' => 'SOA-2026-11-001', 'customer' => 'ABC Company', 'period' => 'Nov 1–30, 2026', 'type' => 'Final', 'issued_at' => '2026-12-01', 'due_date' => '2026-12-15', 'total_due' => 5000.00, 'status' => 'Issued'],
        ]);
    }

    /**
     * SOA detail. Mirrors the illustrative statement in the client requirements.
     */
    public function find(int $id): object
    {
        $statement = $this->all()->firstWhere('id', $id) ?? abort(404);

        $statement->customer_address = 'Customer address';
        $statement->lines = SampleData::collect([
            ['date' => '2026-12-03', 'reference' => 'SR-001', 'amount' => 5000.00],
            ['date' => '2026-12-10', 'reference' => 'SR-002', 'amount' => 3500.00],
            ['date' => '2026-12-18', 'reference' => 'SR-003', 'amount' => 7500.00],
            ['date' => '2026-12-27', 'reference' => 'SR-004', 'amount' => 4000.00],
        ]);
        $statement->payments = SampleData::collect([
            ['date' => '2026-12-12', 'reference' => 'OR-0051', 'method' => 'Cash', 'amount' => 6000.00],
            ['date' => '2026-12-20', 'reference' => 'OR-0057', 'method' => 'Bank transfer', 'amount' => 4000.00],
        ]);
        $statement->total_purchases = $statement->lines->sum('amount');
        $statement->previous_balance = 5000.00;
        $statement->total_payments = $statement->payments->sum('amount');
        $statement->outstanding = $statement->total_purchases + $statement->previous_balance - $statement->total_payments;

        return $statement;
    }
}
