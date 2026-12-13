<?php

namespace App\Services\Billing;

use App\Support\DocumentNumber;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Statements of Account (SOA).
 *
 * Billing is monthly: the final statement covers one completed calendar month
 * (every credit sale and payment of that customer in it), is printed and
 * handed to the customer in person, and is due config('okaynauto.billing_due_days')
 * days after the month ends.
 *
 * A month left unpaid is billed again on the next statement, which then
 * covers both months (October unpaid when November closes: an
 * October – November SOA). See coverage().
 *
 * - Final (month-end): the monthly bill described above.
 * - As-of: from the start of a month up to a chosen day, for checking a
 *   balance mid-month. Not a bill.
 *
 * Each shows the previous balance, the charges (credit sales) and payments in
 * the period, the running balance, and the receipts still unpaid at the end.
 *
 * Frontend-first: built from Ledger's sample records. Keep the method names
 * and returned shapes in the backend phase.
 */
class StatementService
{
    public const FINAL = 'final';

    public const AS_OF = 'as_of';

    public function __construct(private Ledger $ledger, private CustomerService $customers) {}

    /**
     * Statement period for the request: a completed month (final) or the
     * start of a month up to a day (as-of). Bad or future values fall back to
     * the last completed month or today.
     *
     * @return array{type: string, start: string, end: string, month: string, date: string, label: string}
     */
    public function period(?string $type, ?string $month, ?string $date): array
    {
        $today = $this->ledger->today();
        $months = $this->months();

        if ($type === self::AS_OF) {
            $end = rescue(fn () => Carbon::parse($date), $today, false);
            $end = $end->gt($today) ? $today->copy() : $end;

            return [
                'type' => self::AS_OF,
                'start' => $end->copy()->startOfMonth()->toDateString(),
                'end' => $end->toDateString(),
                'month' => array_key_first($months),
                'date' => $end->toDateString(),
                'label' => 'As of '.$end->format('M d, Y'),
            ];
        }

        $month = array_key_exists((string) $month, $months) ? $month : array_key_first($months);
        $start = Carbon::parse($month.'-01');

        return [
            'type' => self::FINAL,
            'start' => $start->toDateString(),
            'end' => $start->copy()->endOfMonth()->toDateString(),
            'month' => $month,
            'date' => $today->toDateString(),
            'label' => 'Month ending '.$start->copy()->endOfMonth()->format('M d, Y'),
        ];
    }

    /**
     * Completed months a final statement can be made for, newest first
     * ("2026-11" => "November 2026").
     *
     * @return array<string, string>
     */
    public function months(int $count = 6): array
    {
        $month = $this->ledger->today()->startOfMonth()->subMonthNoOverflow();
        $months = [];

        for ($i = 0; $i < $count; $i++) {
            $months[$month->format('Y-m')] = $month->format('F Y');
            $month->subMonthNoOverflow();
        }

        return $months;
    }

    /**
     * One line per customer for the period: previous balance, charges,
     * payments and ending balance. Customers with nothing to show are left out.
     *
     * @param  array{start: string, end: string}  $period
     */
    public function list(array $period): Collection
    {
        return collect($this->customers->options())
            ->map(fn ($name, $id) => $this->totals($id, $name, $this->coverage($id, $period)))
            ->filter(fn ($s) => $s->previous_balance != 0 || $s->charges != 0 || $s->payments != 0)
            ->values();
    }

    /**
     * The full statement of one customer for the period, or a 404.
     *
     * @param  array{type: string, start: string, end: string, label: string}  $period
     */
    public function forCustomer(int $customerId, array $period): object
    {
        $customer = $this->customers->find($customerId);
        $period = $this->coverage($customerId, $period);
        $statement = $this->totals($customerId, $customer->name, $period);
        $balance = $statement->previous_balance;

        $statement->customer = $customer;
        $statement->number = DocumentNumber::make('SOA', $customerId, 3).'-'.Carbon::parse($period['end'])->format('Ymd');
        $statement->due_date = Ledger::dueDate($period['end']);
        // A month-end statement is issued the day after the cutoff; an as-of one the day it is printed.
        $statement->issued_on = $period['type'] === self::FINAL
            ? Carbon::parse($period['end'])->addDay()->toDateString()
            : $this->ledger->today()->toDateString();
        $statement->lines = $this->activity($customerId, $period)->each(function ($line) use (&$balance) {
            $balance = round($balance + $line->charge - $line->payment, 2);
            $line->balance = $balance;
        });

        $open = $this->ledger->receipts($period['end'])->where('customer_id', $customerId)->where('balance', '>', 0)->values();
        $statement->open_receipts = $open->reverse()->values(); // newest first
        $statement->aging = $this->customers->aging($open);

        return $statement;
    }

    /**
     * The months one customer's statement covers. A month whose bill is past
     * due is billed again on the next statement, so the statement starts at
     * the oldest month with a receipt still overdue at the closing date:
     * October (due Nov 7) unpaid when November closes gives an
     * October – November SOA. A month not yet due stays on its own SOA.
     *
     * @param  array{type: string, start: string, end: string, label: string}  $period
     * @return array{type: string, start: string, end: string, label: string, covers: string}
     */
    private function coverage(int $customerId, array $period): array
    {
        $oldestUnpaid = $this->ledger->receipts($period['end'])
            ->where('customer_id', $customerId)->where('days_overdue', '>', 0)->min('date');

        if ($oldestUnpaid && $oldestUnpaid < $period['start']) {
            $period['start'] = Carbon::parse($oldestUnpaid)->startOfMonth()->toDateString();
        }

        $from = Carbon::parse($period['start']);
        $to = Carbon::parse($period['end']);
        $period['covers'] = match (true) {
            $from->isSameMonth($to) => $to->format('F Y'),
            $from->isSameYear($to) => $from->format('F').' – '.$to->format('F Y'),
            default => $from->format('F Y').' – '.$to->format('F Y'),
        };

        return $period;
    }

    /**
     * @param  array{type: string, start: string, end: string, label: string, covers: string}  $period
     */
    private function totals(int $customerId, string $name, array $period): object
    {
        $before = Carbon::parse($period['start'])->subDay()->toDateString();
        $activity = $this->activity($customerId, $period);
        $previous = $this->balanceAt($customerId, $before);
        $charges = $activity->sum('charge');
        $payments = $activity->sum('payment');

        return (object) [
            'customer_id' => $customerId,
            'customer' => $name,
            'type' => $period['type'],
            'label' => $period['label'],
            'covers' => $period['covers'],
            'start' => $period['start'],
            'end' => $period['end'],
            'previous_balance' => $previous,
            'charges' => $charges,
            'payments' => $payments,
            'ending_balance' => round($previous + $charges - $payments, 2),
        ];
    }

    /**
     * What the customer owed at the end of a day: charges minus payments up to it
     * (negative when they paid ahead).
     */
    private function balanceAt(int $customerId, string $date): float
    {
        $charges = $this->ledger->receipts($date)->where('customer_id', $customerId)->sum('amount');
        $payments = $this->ledger->payments($date)->where('customer_id', $customerId)->sum('amount');

        return round($charges - $payments, 2);
    }

    /**
     * Charges and payments inside the period, in date order (charges before
     * payments on the same day).
     *
     * @param  array{start: string, end: string}  $period
     */
    private function activity(int $customerId, array $period): Collection
    {
        $inPeriod = fn ($row) => $row->customer_id === $customerId && $row->date >= $period['start'] && $row->date <= $period['end'];

        $charges = $this->ledger->receipts($period['end'])->filter($inPeriod)->map(fn ($r) => (object) [
            'date' => $r->date, 'order' => 0, 'reference' => $r->reference,
            'description' => 'Credit sale: '.$r->description,
            'charge' => $r->amount, 'payment' => 0.0,
        ]);

        $payments = $this->ledger->payments($period['end'])->filter($inPeriod)->map(fn ($p) => (object) [
            'date' => $p->date, 'order' => 1, 'reference' => $p->reference,
            'description' => 'Payment, '.mb_strtolower($p->method->label()).($p->reference_no ? " ({$p->reference_no})" : ''),
            'charge' => 0.0, 'payment' => $p->amount,
        ]);

        return $charges->concat($payments)->sortBy([['date', 'asc'], ['order', 'asc']])->values();
    }
}
