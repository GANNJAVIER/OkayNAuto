<?php

namespace App\Services\Suppliers;

use App\Enums\AuditEvent;
use App\Enums\BalanceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentTerm;
use App\Enums\SupplierStatus;
use App\Services\Admin\AuditLogService;
use App\Services\Inventory\ProductService;
use App\Services\Purchasing\PurchaseRecords;
use App\Support\DocumentNumber;
use App\Support\Format;
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Supplier Management: supplier profiles and agents, accounts payable and
 * payments. What each supplier sells and at what cost is in
 * SupplierCostService. This service reads only the stored deliveries
 * (PurchaseRecords, for its invoices), never PurchaseService, so Purchasing
 * can depend on it.
 *
 * On the database: supplier profiles and agents (phase 1), supplier invoices
 * and payments (phase 2). An invoice's balance is its amount less the posted
 * payments and what supplier returns credited against it.
 */
class SupplierService
{
    /** @var array<int, array<string, mixed>>|null supplier profiles, read once per request */
    private ?array $rows = null;

    /** @var array<int, array<string, mixed>>|null invoices with payments, read once per request */
    private ?array $payableRows = null;

    public function __construct(private ProductService $products, private PurchaseRecords $purchases, private AuditLogService $audit) {}

    /** Invoices due within this many days of SampleData::TODAY are flagged "due soon". */
    public const DUE_SOON_DAYS = 7;

    /**
     * Supplier list with balances, optionally filtered.
     *
     * @param  array{q?: ?string, term?: ?string, status?: ?string}  $filters
     */
    public function suppliers(array $filters = []): Collection
    {
        $payables = $this->payables();

        return SampleData::collect($this->supplierRows())
            ->map(function (object $supplier) use ($payables) {
                $open = $payables->where('supplier_id', $supplier->id)->where('balance', '>', 0);

                $supplier->primary_agent = $supplier->agents->firstWhere('primary', true) ?? $supplier->agents->first();
                $supplier->balance = $open->sum('balance');
                $supplier->overdue = $open->where('status', BalanceStatus::Overdue)->sum('balance');
                $supplier->open_invoices = $open->count();

                return $supplier;
            })
            ->when($filters['q'] ?? null, fn ($rows, $q) => $rows->filter(fn ($s) => $this->matches($q, [
                $s->name, $s->code, $s->phone, ...$s->agents->pluck('name'),
            ])))
            ->when($filters['term'] ?? null, fn ($rows, $term) => $rows->where('payment_term', PaymentTerm::tryFrom($term)))
            ->when($filters['status'] ?? null, fn ($rows, $status) => $rows->where('status', SupplierStatus::tryFrom($status)))
            ->values();
    }

    /**
     * One supplier with agents, invoices and payments. The controller adds
     * products (SupplierCostService) and purchases (PurchaseService).
     */
    public function find(int $id): ?object
    {
        $supplier = $this->suppliers()->firstWhere('id', $id);

        if (! $supplier) {
            return null;
        }

        $supplier->payables = $this->payables()->where('supplier_id', $id)->sortByDesc('invoice_date')->values();
        $supplier->payments = $supplier->payables
            ->flatMap(fn ($payable) => $payable->payments->map(function ($payment) use ($payable) {
                $payment->invoice = $payable->invoice;
                $payment->payable_id = $payable->id;

                return $payment;
            }))
            ->sortByDesc('paid_on')
            ->values();
        $supplier->paid_total = $supplier->payments->where('status', 'posted')->sum('amount');

        return $supplier;
    }

    /**
     * Accounts payable (supplier invoices from accepted deliveries).
     *
     * @param  array{q?: ?string, status?: ?string, supplier?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function payables(array $filters = []): Collection
    {
        $suppliers = collect($this->supplierRows())->keyBy('id');
        $today = Carbon::parse(SampleData::TODAY);
        $invoices = $this->purchases->invoices()->keyBy('delivery_ref');

        // Each invoice is a Purchasing delivery; only its payments are kept here.
        return SampleData::collect($this->payableRows())
            ->map(function (object $payable) use ($suppliers, $today, $invoices) {
                $invoice = $invoices[$payable->delivery_ref];
                foreach (['invoice', 'supplier_id', 'po_ref', 'invoice_date', 'amount'] as $key) {
                    $payable->{$key} = $invoice->{$key};
                }
                $supplier = $suppliers[$payable->supplier_id];
                $posted = $payable->payments->where('status', 'posted');

                $payable->supplier = $supplier['name'];
                $payable->payment_term = $supplier['payment_term'];
                $payable->due_date = Carbon::parse($payable->invoice_date)->addDays($supplier['payment_term']->days())->toDateString();
                $payable->paid = $posted->sum('amount');
                $payable->credited = $invoice->credited;
                $payable->balance = round($payable->amount - $payable->paid - $payable->credited, 2);
                $payable->days_left = (int) $today->diffInDays(Carbon::parse($payable->due_date), false);
                $payable->status = match (true) {
                    $payable->balance <= 0 => BalanceStatus::Paid,
                    $payable->days_left < 0 => BalanceStatus::Overdue,
                    $payable->paid > 0 => BalanceStatus::Partial,
                    default => BalanceStatus::Unpaid,
                };
                $payable->due_soon = $payable->balance > 0 && $payable->days_left >= 0 && $payable->days_left <= self::DUE_SOON_DAYS;

                return $payable;
            })
            ->when($filters['q'] ?? null, fn ($rows, $q) => $rows->filter(fn ($p) => $this->matches($q, [
                $p->invoice, $p->supplier, $p->delivery_ref, $p->po_ref,
            ])))
            ->when($filters['status'] ?? null, fn ($rows, $status) => match ($status) {
                'open' => $rows->where('balance', '>', 0),
                'due_soon' => $rows->where('due_soon', true),
                default => $rows->where('status', BalanceStatus::tryFrom($status)),
            })
            ->when($filters['supplier'] ?? null, fn ($rows, $id) => $rows->where('supplier_id', (int) $id))
            ->when($filters['from'] ?? null, fn ($rows, $from) => $rows->where('due_date', '>=', $from))
            ->when($filters['to'] ?? null, fn ($rows, $to) => $rows->where('due_date', '<=', $to))
            ->sortBy('due_date')
            ->values();
    }

    public function findPayable(int $id): ?object
    {
        $payable = $this->payables()->firstWhere('id', $id);

        if ($payable) {
            $payable->payments = $payable->payments->sortByDesc('paid_on')->values();
        }

        return $payable;
    }

    /**
     * Totals for the payables summary cards.
     *
     * @return array<string, float|int>
     */
    public function payableSummary(): array
    {
        $payables = $this->payables();
        $open = $payables->where('balance', '>', 0);
        $month = substr(SampleData::TODAY, 0, 7);

        return [
            'outstanding' => $open->sum('balance'),
            'open_count' => $open->count(),
            'overdue' => $open->where('status', BalanceStatus::Overdue)->sum('balance'),
            'overdue_count' => $open->where('status', BalanceStatus::Overdue)->count(),
            'due_soon' => $open->where('due_soon', true)->sum('balance'),
            'due_soon_count' => $open->where('due_soon', true)->count(),
            'paid_this_month' => $payables->flatMap->payments
                ->where('status', 'posted')
                ->filter(fn ($payment) => str_starts_with($payment->paid_on, $month))
                ->sum('amount'),
        ];
    }

    /**
     * @return array<int, string> id => name
     */
    public function supplierOptions(): array
    {
        return collect($this->supplierRows())->pluck('name', 'id')->all();
    }

    /**
     * Inventory's products, for linking a product to a supplier.
     *
     * @return array<int, string> id => "name (SKU)"
     */
    public function productOptions(): array
    {
        return $this->products->list()->mapWithKeys(fn ($p) => [$p->id => "{$p->name} ({$p->sku})"])->all();
    }

    /**
     * Supplier profiles only, without balances or products. Purchasing reads
     * these (Suppliers reads Purchasing's deliveries for its costs).
     */
    public function profiles(): Collection
    {
        return SampleData::collect($this->supplierRows());
    }

    /**
     * Case-insensitive "contains" search over several fields.
     *
     * @param  iterable<int, ?string>  $fields
     */
    private function matches(string $query, iterable $fields): bool
    {
        foreach ($fields as $field) {
            if ($field !== null && str_contains(mb_strtolower($field), mb_strtolower(trim($query)))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Adds a supplier with its agents. The code continues the letters: SUP-F, SUP-G…
     *
     * @param  array<string, mixed>  $data  validated supplier form
     */
    public function create(array $data): int
    {
        $id = DB::transaction(function () use ($data) {
            $last = DB::table('suppliers')->lockForUpdate()->orderByDesc('id')->value('code');
            $code = $last ? 'SUP-'.str_increment(substr($last, 4)) : 'SUP-A';
            $id = DB::table('suppliers')->insertGetId($this->columns($data) + [
                'code' => $code, 'status' => SupplierStatus::Active->value, 'since' => today()->toDateString(),
                'created_by' => auth()->id(), 'updated_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $agents = $this->saveAgents($id, $data);

            $this->audit->record('Suppliers', AuditEvent::Created, 'Added supplier', $code, trim($data['name']), [
                ['field' => 'Payment terms', 'old' => null, 'new' => PaymentTerm::from($data['payment_term'])->label()],
                ['field' => 'Agents', 'old' => null, 'new' => $agents ?: null],
            ]);

            return $id;
        });
        $this->rows = null;

        return $id;
    }

    /**
     * Saves a supplier's profile and agents; only changed fields go in the audit trail.
     *
     * @param  array<string, mixed>  $data  validated supplier form
     */
    public function update(int $id, array $data): void
    {
        DB::transaction(function () use ($id, $data) {
            $row = DB::table('suppliers')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $before = collect($this->supplierRows())->firstWhere('id', $id);
            $agentsBefore = collect($before['agents'])->map(fn ($a) => $a['name'].($a['primary'] ? ' (primary)' : ''))->implode(', ');
            $new = $this->columns($data);

            DB::table('suppliers')->where('id', $id)->update($new + ['updated_by' => auth()->id(), 'updated_at' => now()]);
            DB::table('supplier_agents')->where('supplier_id', $id)->delete();
            $agentsAfter = $this->saveAgents($id, $data);

            $labels = ['name' => 'Name', 'payment_term' => 'Payment terms', 'phone' => 'Phone', 'email' => 'Email', 'address' => 'Address', 'tin' => 'TIN', 'notes' => 'Notes'];
            $show = fn (string $key, ?string $value) => $key === 'payment_term' && $value ? PaymentTerm::from($value)->label() : $value;
            $changes = collect($labels)
                ->filter(fn ($label, $key) => (string) $row->{$key} !== (string) $new[$key])
                ->map(fn ($label, $key) => ['field' => $label, 'old' => $show($key, $row->{$key}), 'new' => $show($key, $new[$key])])
                ->values()->all();
            if ($agentsBefore !== $agentsAfter) {
                $changes[] = ['field' => 'Agents', 'old' => $agentsBefore ?: null, 'new' => $agentsAfter ?: null];
            }

            if ($changes) {
                $this->audit->record('Suppliers', AuditEvent::Updated, 'Updated supplier', $row->code, $new['name'], $changes);
            }
        });
        $this->rows = null;
    }

    /**
     * Records a check paid against a supplier invoice. The invoice is locked, so
     * two people paying the same invoice cannot pay more than its balance.
     *
     * @param  array{amount: float|string, paid_on: string, method: string, reference: string, note?: ?string}  $data
     * @return string the payment number (PAY-0042)
     */
    public function recordPayment(int $payableId, array $data): string
    {
        $number = DB::transaction(function () use ($payableId, $data) {
            DB::table('supplier_invoices')->where('id', $payableId)->lockForUpdate()->first() ?? abort(404);
            $this->payableRows = null;
            $payable = $this->findPayable($payableId);
            $amount = round((float) $data['amount'], 2);

            if ($amount > $payable->balance) {
                throw ValidationException::withMessages(['amount' => 'The amount cannot be more than the balance of '.Format::money($payable->balance).'.']);
            }

            $number = DocumentNumber::next('PAY');
            DB::table('supplier_payments')->insert([
                'id' => DocumentNumber::id($number), 'supplier_invoice_id' => $payableId, 'paid_on' => $data['paid_on'], 'amount' => $amount,
                'method' => $data['method'], 'reference' => trim($data['reference']), 'note' => filled($data['note'] ?? null) ? trim($data['note']) : null,
                'recorded_by' => auth()->id(), 'recorded_at' => now(), 'status' => 'posted',
            ]);

            $this->audit->record('Suppliers', AuditEvent::Created, 'Recorded supplier payment', $number,
                Format::money($amount)." to {$payable->supplier} for {$payable->invoice}", [
                    ['field' => 'Check', 'old' => null, 'new' => trim($data['reference'])],
                    ['field' => 'Balance', 'old' => Format::money($payable->balance), 'new' => Format::money($payable->balance - $amount)],
                ], $data['note'] ?? null);

            return $number;
        });
        $this->payableRows = null;

        return $number;
    }

    /**
     * Voids a posted payment (never deleted): the amount is owed again.
     */
    public function voidPayment(int $payableId, string $number, string $reason): void
    {
        DB::transaction(function () use ($payableId, $number, $reason) {
            DB::table('supplier_invoices')->where('id', $payableId)->lockForUpdate()->first() ?? abort(404);
            $payment = DB::table('supplier_payments')->where('id', DocumentNumber::id($number))
                ->where('supplier_invoice_id', $payableId)->lockForUpdate()->first() ?? abort(404);
            if ($payment->status !== 'posted') {
                throw ValidationException::withMessages(['reason' => "Payment {$number} is already voided."]);
            }
            $this->payableRows = null;
            $payable = $this->findPayable($payableId);

            DB::table('supplier_payments')->where('id', $payment->id)->update([
                'status' => 'voided', 'voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => trim($reason),
            ]);

            $this->audit->record('Suppliers', AuditEvent::Voided, 'Voided supplier payment', $number,
                Format::money((float) $payment->amount)." to {$payable->supplier} for {$payable->invoice}", [
                    ['field' => 'Status', 'old' => 'Posted', 'new' => 'Voided'],
                    ['field' => 'Balance', 'old' => Format::money($payable->balance), 'new' => Format::money($payable->balance + (float) $payment->amount)],
                ], trim($reason));
        });
        $this->payableRows = null;
    }

    /**
     * Read the invoices and payments again (after Purchasing added an invoice).
     */
    public function refresh(): void
    {
        $this->payableRows = null;
    }

    /**
     * Deactivates an active supplier or reactivates an inactive one. Suppliers are
     * never deleted: their purchase and payment history must stay.
     */
    public function toggleStatus(int $id): SupplierStatus
    {
        $status = DB::transaction(function () use ($id) {
            $row = DB::table('suppliers')->where('id', $id)->lockForUpdate()->first() ?? abort(404);
            $old = SupplierStatus::from($row->status);
            $new = $old === SupplierStatus::Active ? SupplierStatus::Inactive : SupplierStatus::Active;

            DB::table('suppliers')->where('id', $id)->update(['status' => $new->value, 'updated_by' => auth()->id(), 'updated_at' => now()]);
            $this->audit->record('Suppliers', $new === SupplierStatus::Inactive ? AuditEvent::Voided : AuditEvent::Updated,
                $new === SupplierStatus::Inactive ? 'Deactivated supplier' : 'Reactivated supplier', $row->code, $row->name,
                [['field' => 'Status', 'old' => $old->label(), 'new' => $new->label()]]);

            return $new;
        });
        $this->rows = null;

        return $status;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function columns(array $data): array
    {
        $blank = fn (?string $value) => ($value = trim((string) $value)) === '' ? null : $value;

        return [
            'name' => trim($data['name']), 'payment_term' => $data['payment_term'], 'phone' => trim($data['phone']),
            'email' => $blank($data['email'] ?? null), 'address' => $blank($data['address'] ?? null),
            'tin' => $blank($data['tin'] ?? null), 'notes' => $blank($data['notes'] ?? null),
        ];
    }

    /**
     * Saves the form's agent rows in order; the chosen one (or the first) is primary.
     *
     * @param  array<string, mixed>  $data
     * @return string the agents for the audit trail: "Ramon Dizon (primary), Liza Cortez"
     */
    private function saveAgents(int $supplierId, array $data): string
    {
        $agents = array_values(array_filter((array) ($data['agents'] ?? []), fn ($a) => filled($a['name'] ?? null)));
        $keys = array_keys(array_filter((array) ($data['agents'] ?? []), fn ($a) => filled($a['name'] ?? null)));
        $primary = array_search((string) ($data['primary_agent'] ?? ''), array_map('strval', $keys), true);
        $primary = $primary === false ? 0 : $primary;
        $names = [];

        foreach ($agents as $i => $agent) {
            DB::table('supplier_agents')->insert([
                'supplier_id' => $supplierId, 'name' => trim($agent['name']), 'role' => $agent['role'] ?? null,
                'phone' => $agent['phone'] ?? null, 'messenger' => $agent['messenger'] ?? null,
                'is_primary' => $i === $primary, 'position' => $i,
            ]);
            $names[] = trim($agent['name']).($i === $primary ? ' (primary)' : '');
        }

        return implode(', ', $names);
    }

    /**
     * Supplier profiles with their agents (primary first, then in order), read
     * once per request (the service is scoped).
     *
     * @return array<int, array<string, mixed>>
     */
    private function supplierRows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $agents = DB::table('supplier_agents')->orderBy('supplier_id')->orderByDesc('is_primary')->orderBy('position')->get()->groupBy('supplier_id');

        return $this->rows = DB::table('suppliers')->orderBy('id')->get()->map(fn ($s) => [
            'id' => (int) $s->id, 'code' => $s->code, 'name' => $s->name,
            'payment_term' => PaymentTerm::from($s->payment_term), 'status' => SupplierStatus::from($s->status),
            'phone' => $s->phone, 'email' => $s->email, 'address' => $s->address, 'tin' => $s->tin,
            'since' => (string) $s->since, 'notes' => $s->notes,
            'agents' => $agents->get($s->id, collect())->map(fn ($a) => [
                'name' => $a->name, 'role' => $a->role, 'phone' => $a->phone, 'messenger' => $a->messenger, 'primary' => (bool) $a->is_primary,
            ])->values()->all(),
        ])->all();
    }

    /**
     * Supplier invoices with their payments, newest payment last. The invoice
     * itself (number, date, amount, credits) is the delivery in
     * PurchaseRecords::invoices(); the due date follows the supplier's payment
     * term. Status, paid and balance are computed in payables().
     *
     * @return array<int, array<string, mixed>>
     */
    private function payableRows(): array
    {
        if ($this->payableRows !== null) {
            return $this->payableRows;
        }

        $names = DB::table('users')->pluck('name', 'id');
        $payments = DB::table('supplier_payments')->orderBy('paid_on')->orderBy('id')->get()->groupBy('supplier_invoice_id');

        return $this->payableRows = DB::table('supplier_invoices')->orderBy('id')->get()->map(fn ($invoice) => [
            'id' => (int) $invoice->id,
            'delivery_ref' => DocumentNumber::make('DR', (int) $invoice->delivery_id),
            'adjustment_note' => $invoice->adjustment_note,
            'payments' => $payments->get($invoice->id, collect())->map(fn ($p) => [
                'number' => DocumentNumber::make('PAY', (int) $p->id),
                'paid_on' => (string) $p->paid_on,
                'amount' => (float) $p->amount,
                'method' => PaymentMethod::from($p->method),
                'reference' => $p->reference,
                'recorded_by' => $names[$p->recorded_by] ?? 'System',
                'status' => $p->status,
                // A voided payment shows why it was voided.
                'note' => $p->status === 'voided' ? $p->void_reason : $p->note,
            ])->values()->all(),
        ])->all();
    }
}
