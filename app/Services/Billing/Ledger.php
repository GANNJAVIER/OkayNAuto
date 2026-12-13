<?php

namespace App\Services\Billing;

use App\Enums\BalanceStatus;
use App\Enums\PaymentMethod;
use App\Services\Sales\SaleRecords;
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The billing records every Billing service reads: trusted customers, their
 * credit sales (receipts) and the payments they made.
 *
 * Customers are the customers table (phase 3) and receipts the credit sales
 * (tables sales and sale_items). Payments are still sample data until Billing's
 * phase 4 (customer_payments and payment_allocations); keep the method names
 * and returned shapes.
 * Receipts are not stored here: they are the credit sales in
 * Services/Sales/SaleRecords (same number, customer, date and total), read
 * through SaleRecords::creditSales().
 *
 * Rules (docs/CONVENTIONS.md, section 12):
 * - Billing is monthly: a credit sale goes on its month's statement and is due
 *   config('okaynauto.billing_due_days') days after that month ends.
 * - A payment is applied to the customer's oldest unpaid receipts first.
 *   Whatever is left over is an advance, kept as credit for the customer.
 */
class Ledger
{
    /** The customers table, read once per request (scoped in AppServiceProvider). */
    private ?Collection $customers = null;

    public function __construct(private SaleRecords $sales) {}

    /**
     * Forget what was read, after a customer is saved.
     */
    public function refresh(): void
    {
        $this->customers = null;
    }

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
     * Trusted (credit) customers, in the order they were added (table customers, phase 3).
     */
    public function customers(): Collection
    {
        $this->customers ??= DB::table('customers')->orderBy('id')->get();
        $names = DB::table('users')->pluck('name', 'id');

        // Fresh objects each time: CustomerService adds its totals to them.
        return $this->customers->map(fn ($c) => (object) [
            'id' => (int) $c->id,
            'name' => $c->name,
            'contact_person' => $c->contact_person,
            'phone' => $c->phone,
            'address' => $c->address,
            // Null when staff added the customer and confirmed the owner's approval.
            'approved_by' => $c->approved_by === null ? 'the owner' : ($names[$c->approved_by] ?? 'System'),
            'approved_on' => (string) $c->approved_on,
            'notes' => $c->notes,
            // The owner allowed one credit sale while on hold; the next credit sale uses it up.
            'credit_exception' => $c->credit_exception_at !== null,
            'credit_exception_by' => $c->credit_exception_by === null ? null : ($names[$c->credit_exception_by] ?? 'System'),
            'credit_exception_at' => $c->credit_exception_at === null ? null : substr((string) $c->credit_exception_at, 0, 16),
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
        // Until phase 5 "today" is the sample day (Dec 7) for due dates and aging,
        // but sales and payments saved since then still count.
        $cutoff = $asOf ? $today->toDateString() : max($today->toDateString(), today()->toDateString());

        // Receipts are the credit sales in Sales: never typed here.
        $receipts = $this->sales->creditSales($cutoff)->sortBy([['date', 'asc'], ['id', 'asc']])->values()->each(function ($r) use ($customers) {
            $r->customer = $customers[$r->customer_id]->name;
            $r->due_date = self::dueDate($r->date);
            $r->paid = 0.0;
            $r->balance = $r->amount;
        });

        $payments = SampleData::collect([
            ['id' => 30, 'reference' => 'OR-0030', 'customer_id' => 2, 'date' => '2026-09-05', 'amount' => 2400.00, 'method' => PaymentMethod::Cash, 'reference_no' => null, 'received_by' => 'Ana Reyes', 'notes' => null],
            ['id' => 40, 'reference' => 'OR-0040', 'customer_id' => 1, 'date' => '2026-11-10', 'amount' => 5200.00, 'method' => PaymentMethod::Check, 'reference_no' => 'BPI 0041823', 'received_by' => 'Store Owner', 'notes' => null],
            ['id' => 48, 'reference' => 'OR-0048', 'customer_id' => 1, 'date' => '2026-12-01', 'amount' => 4000.00, 'method' => PaymentMethod::Check, 'reference_no' => 'BDO 0077120', 'received_by' => 'Store Owner', 'notes' => 'Partial payment'],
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
