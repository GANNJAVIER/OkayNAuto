<?php

namespace App\Services\Billing;

use App\Enums\BalanceStatus;
use Illuminate\Support\Collection;

/**
 * Trusted (credit) customers and what they owe.
 *
 * Frontend-first: reads sample records from Ledger. In the backend phase,
 * replace each method body with an Eloquent query and keep the method names
 * and returned shapes, so the views do not change.
 */
class CustomerService
{
    /** Aging buckets by days past due, as on the dashboard chart. */
    public const AGING_BUCKETS = ['Current', '1–30 days', '31–60 days', '60+ days'];

    public function __construct(private Ledger $ledger) {}

    /**
     * Customers matching the list filters, sorted by name, each with its totals.
     *
     * @param  array{q?: ?string, status?: ?string}  $filters
     */
    public function list(array $filters = []): Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $status = $filters['status'] ?? null;

        return $this->all()
            ->when($search !== '', fn ($customers) => $customers->filter(
                fn ($c) => str_contains(mb_strtolower("{$c->name} {$c->contact_person} {$c->phone}"), $search)
            ))
            ->when($status === 'hold', fn ($customers) => $customers->where('credit_hold', true))
            ->when(BalanceStatus::tryFrom($status ?? ''), fn ($customers, $s) => $customers->where('status', $s))
            ->sortBy('name')
            ->values();
    }

    /**
     * Totals for the stat cards on the customers list.
     *
     * @return array<string, int|float>
     */
    public function summary(): array
    {
        $customers = $this->all();

        return [
            'customers' => $customers->count(),
            'receivables' => $customers->sum('balance'),
            'overdue' => $customers->sum('overdue'),
            'on_hold' => $customers->where('credit_hold', true)->count(),
            'advances' => $customers->sum('advance'),
        ];
    }

    /**
     * One customer with their receipts, payments and aging, or a 404.
     */
    public function find(int $id): object
    {
        $customer = $this->all()->firstWhere('id', $id) ?? abort(404);
        $receipts = $this->ledger->receipts()->where('customer_id', $id);

        $customer->open_receipts = $receipts->where('balance', '>', 0)->reverse()->values(); // newest first
        $customer->paid_receipts = $receipts->where('balance', '<=', 0)->reverse()->values();
        $customer->payments = $this->ledger->payments()->where('customer_id', $id)->values();
        $customer->aging = $this->aging($customer->open_receipts);

        return $customer;
    }

    /**
     * Customer names keyed by id, A to Z (for dropdowns).
     *
     * @return array<int, string>
     */
    public function options(): array
    {
        return $this->ledger->customers()->sortBy('name')->pluck('name', 'id')->all();
    }

    /**
     * Customers who owe something, with their balance and status
     * (for the dashboard's receivables card).
     */
    public function balances(): Collection
    {
        return $this->all()->where('balance', '>', 0)
            ->map(fn ($c) => (object) ['customer' => $c->name, 'balance' => $c->balance, 'status' => $c->status])
            ->values();
    }

    /**
     * Unpaid amounts grouped by days past due, across all customers or the
     * given receipts.
     *
     * @return array{labels: array<int, string>, values: array<int, float>}
     */
    public function aging(?Collection $receipts = null): array
    {
        $receipts ??= $this->ledger->receipts()->where('balance', '>', 0);
        $values = array_fill(0, count(self::AGING_BUCKETS), 0.0);

        foreach ($receipts as $receipt) {
            $values[self::bucket($receipt->days_overdue)] += $receipt->balance;
        }

        return ['labels' => self::AGING_BUCKETS, 'values' => $values];
    }

    /**
     * Index of the aging bucket for a number of days past due.
     */
    public static function bucket(int $daysOverdue): int
    {
        return match (true) {
            $daysOverdue <= 0 => 0,
            $daysOverdue <= 30 => 1,
            $daysOverdue <= 60 => 2,
            default => 3,
        };
    }

    /**
     * Every customer with their totals as of today:
     * balance (unpaid receipts), overdue amount, advance (paid ahead),
     * available credit, status, and credit hold (any receipt overdue).
     */
    private function all(): Collection
    {
        $receipts = $this->ledger->receipts()->groupBy('customer_id');
        $payments = $this->ledger->payments()->groupBy('customer_id');

        return $this->ledger->customers()->each(function ($c) use ($receipts, $payments) {
            $mine = $receipts->get($c->id, collect());
            $open = $mine->where('balance', '>', 0);

            $c->balance = $open->sum('balance');
            $c->overdue = $open->where('days_overdue', '>', 0)->sum('balance');
            $c->days_overdue = $open->max('days_overdue') ?? 0;
            $c->oldest_due = $open->min('due_date');
            $c->advance = $payments->get($c->id, collect())->sum('advance');
            $c->available_credit = max($c->credit_limit - $c->balance, 0);
            $c->credit_hold = $c->overdue > 0;
            $c->terms = Ledger::termsLabel();
            $c->status = match (true) {
                $mine->isEmpty() => null,
                $c->balance <= 0 => BalanceStatus::Paid,
                $c->overdue > 0 => BalanceStatus::Overdue,
                $open->where('paid', '>', 0)->isNotEmpty() => BalanceStatus::Partial,
                default => BalanceStatus::Unpaid,
            };
        });
    }
}
