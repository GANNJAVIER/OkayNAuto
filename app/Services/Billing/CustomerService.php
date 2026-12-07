<?php

namespace App\Services\Billing;

use App\Enums\BalanceStatus;
use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Owner-approved trusted customer accounts and their receivables.
 *
 * No credit limit. Overdue accounts may be restricted from further credit
 * purchases, with owner exceptions.
 */
class CustomerService
{
    public function all(): Collection
    {
        return SampleData::collect([
            ['id' => 1, 'name' => 'ABC Company', 'contact_person' => 'Ana Bautista', 'contact' => '0918 000 1001', 'balance' => 15000.00, 'status' => BalanceStatus::Partial, 'credit_restricted' => false, 'approved_at' => '2025-03-10'],
            ['id' => 2, 'name' => 'Rizal Trucking', 'contact_person' => 'Ramon Rizal', 'contact' => '0918 000 1002', 'balance' => 22350.00, 'status' => BalanceStatus::Overdue, 'credit_restricted' => true, 'approved_at' => '2024-08-22'],
            ['id' => 3, 'name' => 'Lopez Transport', 'contact_person' => 'Liza Lopez', 'contact' => '0918 000 1003', 'balance' => 0.00, 'status' => BalanceStatus::Paid, 'credit_restricted' => false, 'approved_at' => '2025-11-02'],
            ['id' => 4, 'name' => 'Garcia Hardware', 'contact_person' => 'Gilbert Garcia', 'contact' => '0918 000 1004', 'balance' => 8640.00, 'status' => BalanceStatus::Unpaid, 'credit_restricted' => false, 'approved_at' => '2026-01-15'],
        ]);
    }

    public function find(int $id): object
    {
        $customer = $this->all()->firstWhere('id', $id) ?? abort(404);

        $customer->address = 'Customer address';
        $customer->receivables = SampleData::collect([
            ['date' => '2026-12-03', 'reference' => 'SR-001', 'amount' => 5000.00],
            ['date' => '2026-12-10', 'reference' => 'SR-002', 'amount' => 3500.00],
            ['date' => '2026-12-18', 'reference' => 'SR-003', 'amount' => 7500.00],
            ['date' => '2026-12-27', 'reference' => 'SR-004', 'amount' => 4000.00],
        ]);

        return $customer;
    }

    /**
     * Receivables aging buckets for the dashboard and reports.
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public function aging(): array
    {
        return [
            'labels' => ['Current', '1–30 days', '31–60 days', '60+ days'],
            'values' => [23640, 14200, 6500, 1650],
        ];
    }
}
