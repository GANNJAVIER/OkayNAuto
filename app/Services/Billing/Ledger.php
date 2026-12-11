<?php

namespace App\Services\Billing;

use App\Enums\BalanceStatus;
use App\Enums\PaymentMethod;
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The billing records every Billing service reads: trusted customers, their
 * credit sales (receipts) and the payments they made.
 *
 * Frontend-first: the records are sample data. In the backend phase they
 * become the customers, sales (credit) and customer_payments tables plus a
 * payment_allocations table; keep the method names and returned shapes.
 * Each receipt here is a credit sale in Services/Sales/SaleService with the
 * same number, customer, date and total (tests/Feature/SalesRulesTest checks it).
 *
 * Rules (docs/CONVENTIONS.md, section 12):
 * - Billing is monthly: a credit sale goes on its month's statement and is due
 *   config('okaynauto.billing_due_days') days after that month ends.
 * - A payment is applied to the customer's oldest unpaid receipts first.
 *   Whatever is left over is an advance, kept as credit for the customer.
 */
class Ledger
{
    public function today(): Carbon
    {
        return Carbon::parse(SampleData::TODAY);
    }

    /**
     * When a credit sale made on the given day must be paid: the end of its
     * month (its statement's closing date) plus the billing due days.
     */
    public static function dueDate(string $date): string
    {
        return Carbon::parse($date)->endOfMonth()->startOfDay()
            ->addDays((int) config('okaynauto.billing_due_days'))->toDateString();
    }

    /**
     * The payment terms in words, for screens and printed statements.
     */
    public static function termsLabel(): string
    {
        return 'Billed monthly, due '.(int) config('okaynauto.billing_due_days').' days after month-end';
    }

    /**
     * Trusted (credit) customers, in the order they were approved.
     */
    public function customers(): Collection
    {
        return SampleData::collect([
            ['id' => 1, 'name' => 'ABC Company', 'contact_person' => 'Carlos Mendoza', 'phone' => '0917 555 0101', 'address' => 'Purok 2, Brgy. Poblacion', 'credit_limit' => 30000.00, 'approved_by' => 'Store Owner', 'approved_on' => '2026-03-14', 'notes' => 'Fleet of delivery vans; pays by check.'],
            ['id' => 2, 'name' => 'Rizal Trucking', 'contact_person' => 'Lito Rizal', 'phone' => '0918 555 0144', 'address' => 'National Highway, Brgy. San Roque', 'credit_limit' => 25000.00, 'approved_by' => 'Store Owner', 'approved_on' => '2026-05-02', 'notes' => null],
            ['id' => 3, 'name' => 'Garcia Hardware', 'contact_person' => 'Elena Garcia', 'phone' => '0927 555 0178', 'address' => 'Rizal St., Brgy. Centro', 'credit_limit' => 15000.00, 'approved_by' => 'Store Owner', 'approved_on' => '2026-06-20', 'notes' => null],
            ['id' => 4, 'name' => 'Santos Auto Repair', 'contact_person' => 'Ramon Santos', 'phone' => '0935 555 0112', 'address' => 'Mabini St., Brgy. Malinis', 'credit_limit' => 10000.00, 'approved_by' => 'Store Owner', 'approved_on' => '2026-08-09', 'notes' => 'Sometimes pays ahead.'],
            ['id' => 5, 'name' => 'Lopez Transport', 'contact_person' => 'Grace Lopez', 'phone' => '0945 555 0190', 'address' => 'Bonifacio Ave., Brgy. Bagong Silang', 'credit_limit' => 20000.00, 'approved_by' => 'Store Owner', 'approved_on' => '2026-11-30', 'notes' => 'New account.'],
        ]);
    }

    /**
     * Every credit sale up to the given day (default today), oldest first, with
     * what had been paid on it, its balance and status as of that day.
     */
    public function receipts(?string $asOf = null): Collection
    {
        return $this->ledger($asOf)['receipts'];
    }

    /**
     * Every customer payment up to the given day (default today), newest first,
     * with the receipts it was applied to and the advance left over.
     */
    public function payments(?string $asOf = null): Collection
    {
        return $this->ledger($asOf)['payments'];
    }

    /**
     * Splits a payment over open receipts, oldest first.
     * resources/js/pages/billing-payment.js mirrors this for the live preview.
     *
     * @param  Collection  $openReceipts  receipts with a balance, oldest first
     * @return array{allocations: array<int, array{receipt_id: int, amount: float}>, advance: float}
     */
    public static function allocate(Collection $openReceipts, float $amount): array
    {
        $left = round($amount, 2);
        $allocations = [];

        foreach ($openReceipts as $receipt) {
            if ($left <= 0) {
                break;
            }
            $applied = round(min($left, $receipt->balance), 2);
            if ($applied > 0) {
                $allocations[] = ['receipt_id' => $receipt->id, 'amount' => $applied];
                $left = round($left - $applied, 2);
            }
        }

        return ['allocations' => $allocations, 'advance' => max($left, 0.0)];
    }

    /**
     * Replays every payment up to $asOf in date order against the receipts
     * that were open on that day, so the oldest-first rule always holds.
     *
     * @return array{receipts: Collection, payments: Collection}
     */
    private function ledger(?string $asOf = null): array
    {
        $customers = $this->customers()->keyBy('id');
        $today = $asOf ? Carbon::parse($asOf) : $this->today();
        $cutoff = $today->toDateString();

        $receipts = SampleData::collect([
            ['id' => 50, 'customer_id' => 2, 'reference' => 'SR-0050', 'date' => '2026-08-10', 'amount' => 2400.00, 'description' => 'Brake pads (2 sets)'],
            ['id' => 71, 'customer_id' => 2, 'reference' => 'SR-0071', 'date' => '2026-09-01', 'amount' => 1650.00, 'description' => 'Engine oil 10W-40 (6)'],
            ['id' => 98, 'customer_id' => 2, 'reference' => 'SR-0098', 'date' => '2026-10-02', 'amount' => 6500.00, 'description' => 'Brake pads (5 sets), spark plug'],
            ['id' => 102, 'customer_id' => 1, 'reference' => 'SR-0102', 'date' => '2026-10-15', 'amount' => 5200.00, 'description' => 'Engine oil, oil filters'],
            ['id' => 110, 'customer_id' => 4, 'reference' => 'SR-0110', 'date' => '2026-11-05', 'amount' => 3000.00, 'description' => 'Spark plugs, headlight bulbs'],
            ['id' => 118, 'customer_id' => 2, 'reference' => 'SR-0118', 'date' => '2026-10-25', 'amount' => 14200.00, 'description' => 'Batteries (3), brake pads, coolant, ATF'],
            ['id' => 121, 'customer_id' => 1, 'reference' => 'SR-0121', 'date' => '2026-11-12', 'amount' => 9800.00, 'description' => 'Brake pads (8 sets)'],
            ['id' => 125, 'customer_id' => 3, 'reference' => 'SR-0125', 'date' => '2026-11-20', 'amount' => 7880.00, 'description' => 'Engine oil (case), coolant, spark plugs'],
            ['id' => 130, 'customer_id' => 1, 'reference' => 'SR-0130', 'date' => '2026-11-28', 'amount' => 6500.00, 'description' => 'Transmission fluid, oil filters'],
            ['id' => 163, 'customer_id' => 3, 'reference' => 'SR-0163', 'date' => '2026-12-07', 'amount' => 760.00, 'description' => 'Coolant (4L)'],
            ['id' => 166, 'customer_id' => 1, 'reference' => 'SR-0166', 'date' => '2026-12-07', 'amount' => 2700.00, 'description' => 'Air filters, engine oil'],
        ])->filter(fn ($r) => $r->date <= $cutoff)->sortBy([['date', 'asc'], ['id', 'asc']])->values()->each(function ($r) use ($customers) {
            $r->customer = $customers[$r->customer_id]->name;
            $r->due_date = self::dueDate($r->date);
            $r->paid = 0.0;
            $r->balance = $r->amount;
        });

        $payments = SampleData::collect([
            ['id' => 30, 'reference' => 'OR-0030', 'customer_id' => 2, 'date' => '2026-09-05', 'amount' => 2400.00, 'method' => PaymentMethod::Cash, 'reference_no' => null, 'received_by' => 'Ana Reyes', 'notes' => null],
            ['id' => 40, 'reference' => 'OR-0040', 'customer_id' => 1, 'date' => '2026-11-10', 'amount' => 5200.00, 'method' => PaymentMethod::Check, 'reference_no' => 'BPI 0041823', 'received_by' => 'Store Owner', 'notes' => null],
            ['id' => 48, 'reference' => 'OR-0048', 'customer_id' => 1, 'date' => '2026-12-01', 'amount' => 4000.00, 'method' => PaymentMethod::BankTransfer, 'reference_no' => 'BDO TRF 77120', 'received_by' => 'Store Owner', 'notes' => 'Partial payment'],
            ['id' => 52, 'reference' => 'OR-0052', 'customer_id' => 4, 'date' => '2026-12-05', 'amount' => 5000.00, 'method' => PaymentMethod::Cash, 'reference_no' => null, 'received_by' => 'Ana Reyes', 'notes' => 'Paid ahead for next orders'],
        ])->filter(fn ($p) => $p->date <= $cutoff)->sortBy([['date', 'asc'], ['id', 'asc']])->values();

        foreach ($payments as $payment) {
            $open = $receipts->filter(fn ($r) => $r->customer_id === $payment->customer_id && $r->date <= $payment->date && $r->balance > 0);
            $split = self::allocate($open, $payment->amount);

            $payment->customer = $customers[$payment->customer_id]->name;
            $payment->advance = $split['advance'];
            $payment->allocations = collect($split['allocations'])->map(function ($a) use ($receipts) {
                $receipt = $receipts->firstWhere('id', $a['receipt_id']);
                $receipt->paid = round($receipt->paid + $a['amount'], 2);
                $receipt->balance = round($receipt->amount - $receipt->paid, 2);

                return (object) ['receipt_id' => $receipt->id, 'reference' => $receipt->reference, 'date' => $receipt->date, 'amount' => $a['amount']];
            });
            $payment->applied = $payment->allocations->sum('amount');
        }

        $receipts->each(function ($r) use ($today) {
            $due = Carbon::parse($r->due_date);
            $r->days_overdue = $r->balance > 0 && $due->lt($today) ? (int) $due->diffInDays($today) : 0;
            $r->status = match (true) {
                $r->balance <= 0 => BalanceStatus::Paid,
                $r->days_overdue > 0 => BalanceStatus::Overdue,
                $r->paid > 0 => BalanceStatus::Partial,
                default => BalanceStatus::Unpaid,
            };
        });

        return ['receipts' => $receipts, 'payments' => $payments->reverse()->values()];
    }
}
