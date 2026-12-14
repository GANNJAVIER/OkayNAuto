<?php

namespace App\Services\Billing;

use App\Enums\BalanceStatus;
use App\Enums\PaymentMethod;
use App\Services\Sales\SaleRecords;
use App\Support\DocumentNumber;
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The billing records every Billing service reads: trusted customers, their
 * credit sales (receipts) and the payments they made.
 *
 * Customers are the customers table (phase 3), receipts the credit sales
 * (tables sales and sale_items), and payments and refunds the customer_payments
 * and customer_refunds tables (phase 4). Which receipts a payment paid is
 * worked out here, never stored.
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

    /** @var array{payments: Collection, refunds: Collection}|null payments and refunds as stored */
    private ?array $rows = null;

    /** @var array<string, array<string, Collection>> replays by cut-off day */
    private array $ledgers = [];

    public function __construct(private SaleRecords $sales) {}

    /**
     * Forget what was read, after a customer, sale, payment or refund is saved.
     */
    public function refresh(): void
    {
        $this->customers = null;
        $this->rows = null;
        $this->ledgers = [];
        $this->sales->refresh();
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
     * Every posted customer payment up to the given day (default today), newest
     * first, with the receipts it paid (oldest first, including later credit
     * sales its advance paid), the advance still unused and how much of it was
     * refunded. Voided payments are left out: see voidedPayments().
     */
    public function payments(?string $asOf = null): Collection
    {
        return $this->ledger($asOf)['payments'];
    }

    /**
     * Voided payments, newest first: kept in the history, counted for nothing.
     */
    public function voidedPayments(): Collection
    {
        return $this->ledger()['voided'];
    }

    /**
     * Refunds of advances up to the given day (default today), newest first.
     */
    public function refunds(?string $asOf = null): Collection
    {
        return $this->ledger($asOf)['refunds'];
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
     * Replays everything up to $asOf in date order, per customer: each credit
     * sale (receipt) is first paid from any advance the customer has, each
     * payment pays the open receipts oldest first and keeps what is left as an
     * advance, and each refund pays an advance back (oldest advance first).
     * On the same day: receipts, then payments, then refunds. Voided payments
     * count for nothing. Read once per request and cut-off day.
     *
     * @return array{receipts: Collection, payments: Collection, voided: Collection, refunds: Collection}
     */
    private function ledger(?string $asOf = null): array
    {
        $today = $asOf ? Carbon::parse($asOf) : $this->today();
        // Until phase 5 "today" is the sample day (Dec 7) for due dates and aging,
        // but sales and payments saved since then still count.
        $cutoff = $asOf ? $today->toDateString() : max($today->toDateString(), today()->toDateString());
        $key = ($asOf ? 'at ' : 'now ').$cutoff;
        if (isset($this->ledgers[$key])) {
            return $this->ledgers[$key];
        }

        $customers = $this->customers()->keyBy('id');
        $rows = $this->rows();

        // Receipts are the credit sales in Sales: never typed here.
        // Thousands of receipts with the generated history: plain sorts and one due date per month.
        $receipts = $this->sales->creditSales($cutoff)->all();
        usort($receipts, fn ($a, $b) => [$a->date, $a->id] <=> [$b->date, $b->id]);
        $dueDates = [];
        $receipts = collect($receipts)->each(function ($r) use ($customers, &$dueDates) {
            $r->customer = $customers[$r->customer_id]->name;
            $r->due_date = $dueDates[substr($r->date, 0, 7)] ??= self::dueDate($r->date);
            $r->paid = 0.0;
            $r->balance = $r->amount;
        });

        $all = $rows['payments']->filter(fn ($p) => $p->date <= $cutoff)->map(function ($p) use ($customers) {
            $p = clone $p;
            $p->customer = $customers[$p->customer_id]->name;
            $p->advance = 0.0;   // credit left over, still unused
            $p->refunded = 0.0;  // advance paid back to the customer
            $p->allocations = collect();

            return $p;
        });
        $payments = $all->where('status', 'posted')->values();
        $refunds = $rows['refunds']->filter(fn ($r) => $r->date <= $cutoff)->map(function ($r) use ($customers) {
            $r = clone $r;
            $r->customer = $customers[$r->customer_id]->name;
            $r->uncovered = 0.0; // refunded beyond the advance (never, unless a payment was corrected or voided after)

            return $r;
        })->values();

        $events = [];
        foreach ([0 => $receipts, 1 => $payments, 2 => $refunds] as $order => $items) {
            foreach ($items as $item) {
                $events[] = ['date' => $item->date, 'order' => $order, 'id' => $item->id, 'item' => $item];
            }
        }
        usort($events, fn ($a, $b) => [$a['date'], $a['order'], $a['id']] <=> [$b['date'], $b['order'], $b['id']]);

        $apply = function (object $payment, object $receipt, float $amount) {
            $receipt->paid = round($receipt->paid + $amount, 2);
            $receipt->balance = round($receipt->amount - $receipt->paid, 2);
            $payment->allocations->push((object) ['receipt_id' => $receipt->id, 'reference' => $receipt->reference, 'date' => $receipt->date, 'amount' => $amount]);
        };

        // Looked up by id and by customer: with the generated history there are thousands of receipts.
        $receiptsById = $receipts->keyBy('id');
        $receiptsOf = $receipts->groupBy('customer_id');
        $paymentsOf = $payments->groupBy('customer_id');

        foreach ($events as $event) {
            $item = $event['item'];
            $credit = $event['order'] === 1 ? collect() : $paymentsOf->get($item->customer_id, collect())
                ->filter(fn ($p) => $p->advance > 0 && $p->date <= $event['date']);

            if ($event['order'] === 0) {         // a credit sale: paid from the customer's advance first
                foreach ($credit as $payment) {
                    $used = round(min($payment->advance, $item->balance), 2);
                    if ($used > 0) {
                        $apply($payment, $item, $used);
                        $payment->advance = round($payment->advance - $used, 2);
                    }
                }
            } elseif ($event['order'] === 1) {   // a payment: oldest open receipts first
                $open = $receiptsOf->get($item->customer_id, collect())->filter(fn ($r) => $r->date <= $item->date && $r->balance > 0);
                $split = self::allocate($open, $item->amount);
                foreach ($split['allocations'] as $a) {
                    $apply($item, $receiptsById[$a['receipt_id']], $a['amount']);
                }
                $item->advance = $split['advance'];
            } else {                             // a refund: pays back the oldest advance first
                $left = $item->amount;
                foreach ($credit as $payment) {
                    $used = round(min($payment->advance, $left), 2);
                    $payment->advance = round($payment->advance - $used, 2);
                    $payment->refunded = round($payment->refunded + $used, 2);
                    $left = round($left - $used, 2);
                }
                $item->uncovered = max($left, 0.0);
            }
        }

        $all->each(fn ($p) => $p->applied = round($p->allocations->sum('amount'), 2));

        $receipts->each(function ($r) use ($today) {
            $r->days_overdue = $r->balance > 0 && $r->due_date < $today->toDateString() ? (int) Carbon::parse($r->due_date)->diffInDays($today) : 0;
            $r->status = match (true) {
                $r->balance <= 0 => BalanceStatus::Paid,
                $r->days_overdue > 0 => BalanceStatus::Overdue,
                $r->paid > 0 => BalanceStatus::Partial,
                default => BalanceStatus::Unpaid,
            };
        });

        $newestFirst = fn (Collection $rows) => $rows->sortBy([['date', 'desc'], ['id', 'desc']])->values();

        return $this->ledgers[$key] = [
            'receipts' => $receipts,
            'payments' => $newestFirst($payments),
            'voided' => $newestFirst($all->where('status', 'voided')),
            'refunds' => $newestFirst($refunds),
        ];
    }

    /**
     * Payments (with their corrections) and refunds as stored, oldest first.
     *
     * @return array{payments: Collection, refunds: Collection}
     */
    private function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $names = DB::table('users')->pluck('name', 'id');
        $name = fn ($id) => $id === null ? null : ($names[$id] ?? 'System');
        $corrections = DB::table('customer_payment_corrections')->orderBy('corrected_at')->orderBy('id')->get()->groupBy('customer_payment_id');

        $payments = DB::table('customer_payments')->orderBy('paid_on')->orderBy('id')->get()->map(fn ($p) => (object) [
            'id' => (int) $p->id,
            'reference' => DocumentNumber::make('OR', (int) $p->id),
            'customer_id' => (int) $p->customer_id,
            'date' => (string) $p->paid_on,
            'amount' => (float) $p->amount,
            'method' => PaymentMethod::from($p->method),
            'reference_no' => $p->reference_no,
            'received_by' => $name($p->received_by),
            'recorded_at' => substr((string) $p->recorded_at, 0, 16),
            'notes' => $p->notes,
            'status' => $p->status,
            'voided_at' => $p->voided_at === null ? null : substr((string) $p->voided_at, 0, 16),
            'voided_by' => $name($p->voided_by),
            'void_reason' => $p->void_reason,
            'corrections' => $corrections->get($p->id, collect())->map(fn ($c) => (object) [
                'at' => substr((string) $c->corrected_at, 0, 16), 'by' => $name($c->corrected_by), 'reason' => $c->reason,
                'old_amount' => (float) $c->old_amount, 'old_method' => PaymentMethod::from($c->old_method), 'old_reference_no' => $c->old_reference_no,
                'new_amount' => (float) $c->new_amount, 'new_method' => PaymentMethod::from($c->new_method), 'new_reference_no' => $c->new_reference_no,
            ])->values(),
        ]);

        $refunds = DB::table('customer_refunds')->orderBy('refunded_on')->orderBy('id')->get()->map(fn ($r) => (object) [
            'id' => (int) $r->id,
            'customer_id' => (int) $r->customer_id,
            'date' => (string) $r->refunded_on,
            'amount' => (float) $r->amount,
            'method' => PaymentMethod::from($r->method),
            'reference_no' => $r->reference_no,
            'reason' => $r->reason,
            'refunded_by' => $name($r->refunded_by),
        ]);

        return $this->rows = ['payments' => $payments, 'refunds' => $refunds];
    }
}
