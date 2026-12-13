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
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Supplier Management: supplier profiles and agents, accounts payable and
 * payments. What each supplier sells and at what cost is in
 * SupplierCostService. This service reads only the stored deliveries
 * (PurchaseRecords, for its invoices), never PurchaseService, so Purchasing
 * can depend on it.
 *
 * Phase 1: supplier profiles and agents are on the database (suppliers,
 * supplier_agents); the invoices' payments are still sample rows until
 * Purchasing and payables move in phase 2. Balances and statuses computed
 * here will come from the payments table.
 */
class SupplierService
{
    /** @var array<int, array<string, mixed>>|null supplier profiles, read once per request */
    private ?array $rows = null;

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
                $payable->balance = round($payable->amount - $payable->paid, 2);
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

    // ------------------------------------------------------------------
    // Sample payments (until Purchasing and payables move in phase 2).
    // ------------------------------------------------------------------

    /**
     * Payments on each supplier invoice, by delivery. The invoice itself (number,
     * date, amount) is the delivery in PurchaseRecords::invoices(); the due date
     * follows the supplier's payment term. Status, paid and balance are
     * computed in payables() from the posted payments.
     *
     * @return array<int, array<string, mixed>>
     */
    private function payableRows(): array
    {
        $payment = fn (string $number, string $date, float $amount, PaymentMethod $method, ?string $reference, string $status = 'posted', ?string $note = null) => [
            'number' => $number, 'paid_on' => $date, 'amount' => $amount, 'method' => $method,
            'reference' => $reference, 'recorded_by' => 'Store Owner', 'status' => $status, 'note' => $note,
        ];

        return [
            ['id' => 1, 'delivery_ref' => 'DR-0024', 'payments' => []],
            ['id' => 2, 'delivery_ref' => 'DR-0018', 'payments' => [
                $payment('PAY-0031', '2026-10-15', 20000.00, PaymentMethod::Check, 'MBTC 0045702'),
            ]],
            ['id' => 3, 'delivery_ref' => 'DR-0031', 'payments' => []],
            ['id' => 4, 'delivery_ref' => 'DR-0029', 'payments' => [
                $payment('PAY-0040', '2026-12-03', 5000.00, PaymentMethod::Check, 'MBTC 0045821'),
            ]],
            ['id' => 5, 'delivery_ref' => 'DR-0027', 'payments' => [
                $payment('PAY-0039', '2026-12-02', 5000.00, PaymentMethod::Check, 'MBTC 0045815', 'voided', 'Recorded against the wrong invoice.'),
            ]],
            ['id' => 6, 'delivery_ref' => 'DR-0030', 'payments' => [
                $payment('PAY-0041', '2026-12-05', 6000.00, PaymentMethod::Check, 'MBTC 0045822'),
            ]],
            ['id' => 7, 'delivery_ref' => 'DR-0021', 'payments' => [
                $payment('PAY-0033', '2026-10-30', 10000.00, PaymentMethod::Check, 'MBTC 0045790'),
                $payment('PAY-0037', '2026-11-25', 14800.00, PaymentMethod::Check, 'MBTC 0045811'),
            ]],
            ['id' => 8, 'delivery_ref' => 'DR-0028', 'payments' => []],
            ['id' => 9, 'delivery_ref' => 'DR-0026', 'payments' => [
                $payment('PAY-0035', '2026-11-12', 4250.00, PaymentMethod::Check, 'MBTC 0045801'),
            ]],
        ];
    }
}
