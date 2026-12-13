<?php

namespace App\Services\Billing;

use App\Enums\AuditEvent;
use App\Enums\BalanceStatus;
use App\Services\Admin\AuditLogService;
use App\Services\Admin\SettingService;
use App\Support\Format;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Trusted (credit) customers and what they owe.
 *
 * Customers are the customers table (phase 3), read through Ledger with their
 * receipts (credit sales) and payments. Adding and editing a customer and the
 * owner's credit-hold exception save here and write the audit trail.
 */
class CustomerService
{
    /** Aging buckets by days past due, as on the dashboard chart. */
    public const AGING_BUCKETS = ['Current', '1–30 days', '31–60 days', '60+ days'];

    public function __construct(private Ledger $ledger, private AuditLogService $audit, private SettingService $settings) {}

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
     * Adds a trusted customer. Only the owner approves credit customers: the
     * owner's own entry is the approval; anyone else confirms it on the form.
     *
     * @param  array{name: string, contact_person?: ?string, phone: string, address?: ?string, notes?: ?string}  $data
     */
    public function create(array $data): int
    {
        $user = auth()->user();
        $id = DB::transaction(function () use ($data, $user) {
            $this->ensureNameFree($data['name']);
            $id = DB::table('customers')->insertGetId(self::fields($data) + [
                'approved_on' => today()->toDateString(),
                'approved_by' => $user?->isOwner() ? $user->id : null,
                'added_by' => $user?->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->audit->record('Billing', AuditEvent::Created, 'Added trusted customer', trim($data['name']),
                trim($data['phone']).($user?->isOwner() ? '' : '. Owner approval confirmed by '.$user?->name.'.'), [
                    ['field' => 'Credit', 'old' => null, 'new' => 'Allowed, no credit limit'],
                ]);

            return $id;
        });
        $this->ledger->refresh();

        return $id;
    }

    /**
     * Saves a customer's details, with what changed in the audit trail.
     *
     * @param  array{name: string, contact_person?: ?string, phone: string, address?: ?string, notes?: ?string}  $data
     */
    public function update(int $id, array $data): void
    {
        DB::transaction(function () use ($id, $data) {
            $before = DB::table('customers')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $this->ensureNameFree($data['name'], $id);
            $after = self::fields($data);

            $labels = ['name' => 'Name', 'contact_person' => 'Contact person', 'phone' => 'Phone', 'address' => 'Address', 'notes' => 'Notes'];
            $changes = collect($labels)
                ->filter(fn ($label, $key) => (string) $before->{$key} !== (string) $after[$key])
                ->map(fn ($label, $key) => ['field' => $label, 'old' => $before->{$key}, 'new' => $after[$key]])
                ->values()->all();
            if ($changes === []) {
                return;
            }

            DB::table('customers')->where('id', $id)->update($after + ['updated_at' => now()]);
            $this->audit->record('Billing', AuditEvent::Updated, 'Edited customer', $after['name'], null, $changes);
        });
        $this->ledger->refresh();
    }

    /**
     * Owner: lets a customer on credit hold buy on credit once more. The next
     * credit sale uses it up (SaleService::create()).
     */
    public function allowCreditException(int $id): void
    {
        $customer = $this->find($id);
        if (! $customer->credit_hold) {
            throw ValidationException::withMessages(['customer' => "{$customer->name} is not on credit hold, so no exception is needed."]);
        }

        DB::transaction(function () use ($customer) {
            DB::table('customers')->where('id', $customer->id)->lockForUpdate()->first();
            DB::table('customers')->where('id', $customer->id)->update(['credit_exception_at' => now(), 'credit_exception_by' => auth()->id(), 'updated_at' => now()]);
            $this->audit->record('Billing', AuditEvent::Approved, 'Allowed credit while on hold', $customer->name,
                'One credit sale allowed with '.Format::money($customer->overdue).' overdue.', [
                    ['field' => 'Credit', 'old' => 'On hold', 'new' => 'One credit sale allowed'],
                ]);
        });
        $this->ledger->refresh();
    }

    /**
     * Forget what was read, after a sale or customer is saved elsewhere.
     */
    public function refresh(): void
    {
        $this->ledger->refresh();
    }

    /**
     * @return array{name: string, contact_person: ?string, phone: string, address: ?string, notes: ?string}
     */
    private static function fields(array $data): array
    {
        $text = fn (?string $value) => filled($value) ? trim($value) : null;

        return [
            'name' => trim($data['name']),
            'contact_person' => $text($data['contact_person'] ?? null),
            'phone' => trim($data['phone']),
            'address' => $text($data['address'] ?? null),
            'notes' => $text($data['notes'] ?? null),
        ];
    }

    /**
     * One customer per name, whatever the capitals (the table has a unique index too).
     */
    private function ensureNameFree(string $name, ?int $except = null): void
    {
        $taken = DB::table('customers')->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->when($except, fn ($q) => $q->where('id', '<>', $except))->exists();
        if ($taken) {
            throw ValidationException::withMessages(['name' => 'A customer with this name already exists.']);
        }
    }

    /**
     * Every customer with their totals as of today:
     * balance (unpaid receipts), overdue amount, advance (paid ahead),
     * status, and credit hold (any receipt overdue). Trusted customers have
     * no credit limit (client decision, BR-08).
     */
    private function all(): Collection
    {
        $receipts = $this->ledger->receipts()->groupBy('customer_id');
        $payments = $this->ledger->payments()->groupBy('customer_id');
        $autoHold = (bool) $this->settings->value('billing', 'auto_credit_hold', true);

        return $this->ledger->customers()->each(function ($c) use ($receipts, $payments, $autoHold) {
            $mine = $receipts->get($c->id, collect());
            $open = $mine->where('balance', '>', 0);

            $c->balance = $open->sum('balance');
            $c->overdue = $open->where('days_overdue', '>', 0)->sum('balance');
            $c->days_overdue = $open->max('days_overdue') ?? 0;
            $c->oldest_due = $open->min('due_date');
            $c->advance = $payments->get($c->id, collect())->sum('advance');
            // Settings → Billing → "Automatic credit hold" (on by default).
            $c->credit_hold = $autoHold && $c->overdue > 0;
            // The owner allowed one credit sale while on hold (used up by the next one).
            $c->credit_exception = $c->credit_hold && $c->credit_exception;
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
