<?php

namespace App\Services\Billing;

use App\Enums\PaymentMethod;
use Illuminate\Support\Collection;

/**
 * Payments received from credit customers. Each payment is applied to the
 * customer's oldest unpaid receipts first; any amount left over is an advance.
 *
 * Frontend-first: reads sample records from Ledger. Keep the method names and
 * returned shapes in the backend phase.
 */
class PaymentService
{
    public function __construct(private Ledger $ledger) {}

    /**
     * Payments matching the list filters, newest first.
     *
     * @param  array{q?: ?string, method?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function list(array $filters = []): Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $method = PaymentMethod::tryFrom($filters['method'] ?? '');
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        return $this->ledger->payments()
            ->when($search !== '', fn ($payments) => $payments->filter(
                fn ($p) => str_contains(mb_strtolower("{$p->reference} {$p->customer} {$p->reference_no}"), $search)
            ))
            ->when($method, fn ($payments) => $payments->where('method', $method))
            ->when($from, fn ($payments) => $payments->filter(fn ($p) => $p->date >= $from))
            ->when($to, fn ($payments) => $payments->filter(fn ($p) => $p->date <= $to))
            ->values();
    }

    /**
     * Totals for the stat cards, worked out from the given payments.
     *
     * @return array<string, int|float>
     */
    public function summary(Collection $payments): array
    {
        return [
            'collected' => $payments->sum('amount'),
            'count' => $payments->count(),
            'advances' => $payments->sum('advance'),
        ];
    }

    /**
     * One payment with the receipts it paid, or a 404.
     */
    public function find(int $id): object
    {
        return $this->ledger->payments()->firstWhere('id', $id) ?? abort(404);
    }

    /**
     * A customer's unpaid receipts, oldest first: the order a payment is applied in.
     */
    public function openReceipts(int $customerId): Collection
    {
        return $this->ledger->receipts()
            ->where('customer_id', $customerId)
            ->where('balance', '>', 0)
            ->values();
    }
}
