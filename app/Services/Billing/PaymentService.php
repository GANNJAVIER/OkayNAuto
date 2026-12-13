<?php

namespace App\Services\Billing;

use App\Enums\AuditEvent;
use App\Enums\PaymentMethod;
use App\Services\Admin\AuditLogService;
use App\Support\DocumentNumber;
use App\Support\Format;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Payments received from credit customers, and refunds of advances.
 *
 * Each payment is applied to the customer's oldest unpaid receipts first; any
 * amount left over is an advance, which pays their next credit sales or is
 * refunded on request. Ledger works the split out from the stored payments
 * (customer_payments, phase 4), so correcting or voiding a payment simply
 * changes the record and the split follows. Payments are never deleted:
 * a mistake is voided with a reason, and a correction keeps what the payment
 * said before (customer_payment_corrections).
 */
class PaymentService
{
    public function __construct(private Ledger $ledger, private AuditLogService $audit) {}

    /**
     * Payments matching the list filters, newest first; voided ones are
     * listed too (status "voided"), and count for nothing.
     *
     * @param  array{q?: ?string, method?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function list(array $filters = []): Collection
    {
        $search = mb_strtolower(trim($filters['q'] ?? ''));
        $method = PaymentMethod::tryFrom($filters['method'] ?? '');
        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        return $this->all()
            ->when($search !== '', fn ($payments) => $payments->filter(
                fn ($p) => str_contains(mb_strtolower("{$p->reference} {$p->customer} {$p->reference_no}"), $search)
            ))
            ->when($method, fn ($payments) => $payments->where('method', $method))
            ->when($from, fn ($payments) => $payments->filter(fn ($p) => $p->date >= $from))
            ->when($to, fn ($payments) => $payments->filter(fn ($p) => $p->date <= $to))
            ->values();
    }

    /**
     * Totals for the stat cards, worked out from the given payments (voided ones do not count).
     *
     * @return array<string, int|float>
     */
    public function summary(Collection $payments): array
    {
        $posted = $payments->where('status', 'posted');

        return [
            'collected' => $posted->sum('amount'),
            'count' => $posted->count(),
            'advances' => $posted->sum('advance'),
        ];
    }

    /**
     * One payment with the receipts it paid, or a 404.
     */
    public function find(int $id): object
    {
        return $this->all()->firstWhere('id', $id) ?? abort(404);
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

    /**
     * Number the next payment will get.
     */
    public function nextNumber(): string
    {
        return DocumentNumber::peek('OR');
    }

    /**
     * Records a payment (cash, or a check with its number) and returns it with
     * the receipts it paid.
     *
     * @param  array{customer_id: int, date: string, amount: float, method: string, reference_no?: ?string, notes?: ?string}  $data
     */
    public function record(array $data): object
    {
        $id = $this->transaction(function () use ($data) {
            $customer = $this->lockCustomer((int) $data['customer_id']);
            $method = PaymentMethod::from($data['method']);
            $amount = round((float) $data['amount'], 2);
            $check = $method === PaymentMethod::Cash ? null : trim((string) $data['reference_no']);
            $notes = filled($data['notes'] ?? null) ? trim($data['notes']) : null;

            $number = DocumentNumber::next('OR');
            $id = DocumentNumber::id($number);
            DB::table('customer_payments')->insert([
                'id' => $id, 'customer_id' => $customer->id, 'paid_on' => $data['date'], 'amount' => $amount, 'method' => $method->value,
                'reference_no' => $check, 'notes' => $notes, 'received_by' => auth()->id(), 'recorded_at' => now(),
            ]);

            $this->audit->record('Billing', AuditEvent::Created, 'Recorded customer payment', $number,
                Format::money($amount).' '.mb_strtolower($method->label()).($check ? " ({$check})" : '')." from {$customer->name}.", [
                    ['field' => 'Balance', 'old' => Format::money($customer->balance), 'new' => Format::money(max($customer->balance - $amount, 0))],
                ], $notes);

            return $id;
        });
        $this->ledger->refresh();

        return $this->find($id);
    }

    /**
     * Corrects a payment entered wrongly (amount, method or check number). What
     * it said before is kept; the corrected amount is applied again, oldest
     * receipts first.
     *
     * @param  array{amount: float, method: string, reference_no?: ?string, reason: string}  $data
     */
    public function correct(int $id, array $data): object
    {
        $this->transaction(function () use ($id, $data) {
            $before = $this->lockPayment($id);
            $method = PaymentMethod::from($data['method']);
            $after = [
                'amount' => round((float) $data['amount'], 2),
                'method' => $method->value,
                'reference_no' => $method === PaymentMethod::Cash ? null : trim((string) $data['reference_no']),
            ];
            if (abs($after['amount'] - (float) $before->amount) < 0.005 && $after['method'] === $before->method && $after['reference_no'] === $before->reference_no) {
                throw ValidationException::withMessages(['amount' => 'Nothing was changed: enter what the payment should say.']);
            }

            DB::table('customer_payments')->where('id', $id)->update($after);
            DB::table('customer_payment_corrections')->insert([
                'customer_payment_id' => $id,
                'old_amount' => $before->amount, 'old_method' => $before->method, 'old_reference_no' => $before->reference_no,
                'new_amount' => $after['amount'], 'new_method' => $after['method'], 'new_reference_no' => $after['reference_no'],
                'reason' => trim($data['reason']), 'corrected_by' => auth()->id(), 'corrected_at' => now(),
            ]);
            $this->ensureRefundsCovered((int) $before->customer_id, 'amount');

            $label = fn (string $m) => PaymentMethod::from($m)->label();
            $changes = array_values(array_filter([
                abs($after['amount'] - (float) $before->amount) >= 0.005 ? ['field' => 'Amount', 'old' => Format::money((float) $before->amount), 'new' => Format::money($after['amount'])] : null,
                $after['method'] !== $before->method ? ['field' => 'Paid by', 'old' => $label($before->method), 'new' => $label($after['method'])] : null,
                $after['reference_no'] !== $before->reference_no ? ['field' => 'Check number', 'old' => $before->reference_no, 'new' => $after['reference_no']] : null,
            ]));
            $this->audit->record('Billing', AuditEvent::Updated, 'Corrected customer payment', DocumentNumber::make('OR', $id),
                $this->customerName((int) $before->customer_id).'. Applied again, oldest receipts first.', $changes, trim($data['reason']));
        });
        $this->ledger->refresh();

        return $this->find($id);
    }

    /**
     * Voids a payment recorded by mistake: it stays in the history marked as
     * voided, and the receipts it paid are unpaid again.
     */
    public function void(int $id, string $reason): object
    {
        $this->transaction(function () use ($id, $reason) {
            $payment = $this->lockPayment($id);
            $customerId = (int) $payment->customer_id;
            $balance = $this->balanceOf($customerId);

            DB::table('customer_payments')->where('id', $id)->update([
                'status' => 'voided', 'voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => trim($reason),
            ]);
            $this->ensureRefundsCovered($customerId, 'reason');

            $this->audit->record('Billing', AuditEvent::Voided, 'Voided customer payment', DocumentNumber::make('OR', $id),
                Format::money((float) $payment->amount).' from '.$this->customerName($customerId).'. The receipts it paid are unpaid again.', [
                    ['field' => 'Status', 'old' => 'Posted', 'new' => 'Voided'],
                    ['field' => 'Balance', 'old' => Format::money($balance), 'new' => Format::money($this->balanceOf($customerId))],
                ], trim($reason));
        });
        $this->ledger->refresh();

        return $this->find($id);
    }

    /**
     * Pays part or all of a customer's advance back to them. Whatever is not
     * refunded stays as credit for their next credit sales.
     *
     * @param  array{amount: float, method: string, reference_no?: ?string, reason: string}  $data
     */
    public function refund(int $customerId, array $data): void
    {
        $this->transaction(function () use ($customerId, $data) {
            $customer = $this->lockCustomer($customerId);
            $amount = round((float) $data['amount'], 2);
            if ($customer->advance <= 0) {
                throw ValidationException::withMessages(['amount' => "{$customer->name} has no advance to refund."]);
            }
            if ($amount > $customer->advance + 0.004) {
                throw ValidationException::withMessages(['amount' => 'The refund cannot be more than the advance of '.Format::money($customer->advance).'.']);
            }

            $method = PaymentMethod::from($data['method']);
            $check = $method === PaymentMethod::Cash ? null : trim((string) $data['reference_no']);
            DB::table('customer_refunds')->insert([
                'customer_id' => $customerId, 'refunded_on' => today()->toDateString(), 'amount' => $amount, 'method' => $method->value,
                'reference_no' => $check, 'reason' => trim($data['reason']), 'refunded_by' => auth()->id(), 'created_at' => now(),
            ]);

            $this->audit->record('Billing', AuditEvent::Created, 'Refunded advance', $customer->name,
                Format::money($amount).' '.mb_strtolower($method->label()).($check ? " ({$check})" : '')." paid back to {$customer->name}.", [
                    ['field' => 'Advance', 'old' => Format::money($customer->advance), 'new' => Format::money(round($customer->advance - $amount, 2))],
                ], trim($data['reason']));
        });
        $this->ledger->refresh();
    }

    /**
     * Posted and voided payments, newest first.
     */
    /**
     * Run a write in a transaction. The ledger is replayed inside it to check
     * the result, so it is forgotten afterwards either way: a refused write is
     * rolled back and must not leave its replay behind.
     */
    private function transaction(\Closure $write): mixed
    {
        try {
            return DB::transaction($write);
        } finally {
            $this->ledger->refresh();
        }
    }

    private function all(): Collection
    {
        return $this->ledger->payments()->concat($this->ledger->voidedPayments())
            ->sortBy([['date', 'desc'], ['id', 'desc']])->values();
    }

    /**
     * Locks the customer's row (so two people paying or refunding for one
     * customer wait for each other) and gives their totals, read fresh.
     */
    private function lockCustomer(int $customerId): object
    {
        DB::table('customers')->where('id', $customerId)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['customer_id' => 'Choose the customer who paid.']);
        $this->ledger->refresh();

        return app(CustomerService::class)->find($customerId);
    }

    /**
     * Locks a payment and its customer; only a posted payment can change.
     */
    private function lockPayment(int $id): object
    {
        $payment = DB::table('customer_payments')->where('id', $id)->first() ?? abort(404);
        $this->lockCustomer((int) $payment->customer_id);
        $payment = DB::table('customer_payments')->where('id', $id)->lockForUpdate()->first();
        if ($payment->status !== 'posted') {
            throw ValidationException::withMessages(['reason' => DocumentNumber::make('OR', $id).' is already voided.']);
        }

        return $payment;
    }

    /**
     * After a payment shrinks or is voided, the advance it gave may already have
     * been refunded: then the change is refused (the transaction rolls back).
     */
    private function ensureRefundsCovered(int $customerId, string $field): void
    {
        $this->ledger->refresh();
        $uncovered = $this->ledger->refunds()->where('customer_id', $customerId)->sum('uncovered');
        if ($uncovered > 0) {
            throw ValidationException::withMessages([$field => Format::money($uncovered).' of this payment was already refunded to the customer as an advance. It cannot be taken away now.']);
        }
    }

    private function balanceOf(int $customerId): float
    {
        $this->ledger->refresh();

        return (float) $this->ledger->receipts()->where('customer_id', $customerId)->sum('balance');
    }

    private function customerName(int $customerId): string
    {
        return $this->ledger->customers()->firstWhere('id', $customerId)->name;
    }
}
