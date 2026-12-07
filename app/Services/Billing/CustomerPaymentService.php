<?php

namespace App\Services\Billing;

use App\Support\SampleData;
use Illuminate\Support\Collection;

/**
 * Customer payments (partial, full and advance).
 *
 * Payments are allocated to the oldest unpaid receipts first; any excess is
 * credited to the account or refunded.
 */
class CustomerPaymentService
{
    public function all(): Collection
    {
        return SampleData::collect([
            ['reference' => 'OR-0057', 'date' => '2026-12-20', 'customer' => 'ABC Company', 'method' => 'Bank transfer', 'amount' => 4000.00, 'applied_to' => 'SR-001', 'received_by' => 'Billing'],
            ['reference' => 'OR-0051', 'date' => '2026-12-12', 'customer' => 'ABC Company', 'method' => 'Cash', 'amount' => 6000.00, 'applied_to' => 'SOA-2026-11-001, SR-001', 'received_by' => 'Owner'],
            ['reference' => 'OR-0049', 'date' => '2026-12-08', 'customer' => 'Lopez Transport', 'method' => 'GCash', 'amount' => 3200.00, 'applied_to' => 'SOA-2026-11-003', 'received_by' => 'Billing'],
        ]);
    }

    /**
     * @return array<int, string>
     */
    public function methods(): array
    {
        return ['Cash', 'Check', 'Bank transfer', 'GCash'];
    }
}
