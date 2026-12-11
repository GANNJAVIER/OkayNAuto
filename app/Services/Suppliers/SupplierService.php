<?php

namespace App\Services\Suppliers;

use App\Enums\BalanceStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentTerm;
use App\Enums\SupplierStatus;
use App\Support\SampleData;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Supplier Management: supplier profiles and agents, the products each
 * supplier sells, purchase cost comparison, accounts payable and payments.
 *
 * Frontend-first: every method returns sample data shaped like future
 * Eloquent results. In the backend phase, replace the private *Rows()
 * methods with queries and keep the public method names and shapes, so the
 * views do not change. Balances and statuses computed here will come from
 * the payments table.
 */
class SupplierService
{
    /**
     * Sample "today" used for due-date monitoring, so the demo data always
     * shows the same overdue and due-soon invoices.
     */
    public const AS_OF = '2026-12-08';

    /** Invoices due within this many days are flagged "due soon". */
    public const DUE_SOON_DAYS = 7;

    /**
     * Supplier list with balances, optionally filtered.
     *
     * @param  array{q?: ?string, term?: ?string, status?: ?string}  $filters
     */
    public function suppliers(array $filters = []): Collection
    {
        $payables = $this->payables();
        $products = collect($this->offerRows());

        return SampleData::collect($this->supplierRows())
            ->map(function (object $supplier) use ($payables, $products) {
                $open = $payables->where('supplier_id', $supplier->id)->where('balance', '>', 0);

                $supplier->primary_agent = $supplier->agents->firstWhere('primary', true) ?? $supplier->agents->first();
                $supplier->products_count = $products->where('supplier_id', $supplier->id)->count();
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
     * One supplier with agents, products, invoices, payments and purchases.
     */
    public function find(int $id): ?object
    {
        $supplier = $this->suppliers()->firstWhere('id', $id);

        if (! $supplier) {
            return null;
        }

        $supplier->products = $this->supplierProducts($id);
        $supplier->payables = $this->payables()->where('supplier_id', $id)->sortByDesc('invoice_date')->values();
        $supplier->payments = $supplier->payables
            ->flatMap(fn ($payable) => $payable->payments->map(function ($payment) use ($payable) {
                $payment->invoice = $payable->invoice;
                $payment->payable_id = $payable->id;

                return $payment;
            }))
            ->sortByDesc('paid_on')
            ->values();
        $supplier->purchases = SampleData::collect($this->purchaseRows())->where('supplier_id', $id)->values();
        $supplier->paid_total = $supplier->payments->where('status', 'posted')->sum('amount');

        return $supplier;
    }

    /**
     * Products a supplier sells, with how its cost compares to other suppliers.
     */
    public function supplierProducts(int $supplierId): Collection
    {
        return $this->priceComparison()
            ->flatMap(fn ($product) => $product->offers
                ->where('supplier_id', $supplierId)
                ->map(function ($offer) use ($product) {
                    $offer->product_id = $product->id;
                    $offer->product = $product->name;
                    $offer->part_no = $product->part_no;
                    $offer->category = $product->category;
                    $offer->unit = $product->unit;
                    $offer->supplier_count = $product->offers->count();

                    return $offer;
                }))
            ->values();
    }

    /**
     * Accounts payable (supplier invoices from accepted deliveries).
     *
     * @param  array{q?: ?string, status?: ?string, supplier?: ?string, from?: ?string, to?: ?string}  $filters
     */
    public function payables(array $filters = []): Collection
    {
        $suppliers = collect($this->supplierRows())->keyBy('id');
        $today = Carbon::parse(self::AS_OF);

        return SampleData::collect($this->payableRows())
            ->map(function (object $payable) use ($suppliers, $today) {
                $supplier = $suppliers[$payable->supplier_id];
                $posted = $payable->payments->where('status', 'posted');

                $payable->supplier = $supplier['name'];
                $payable->payment_term = $supplier['payment_term'];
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
            $payable->purchase = SampleData::collect($this->purchaseRows())->firstWhere('reference', $payable->delivery_ref);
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
        $month = substr(self::AS_OF, 0, 7);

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
     * Latest deliveries received from any supplier, newest first (used by the
     * dashboard). Purchasing will own deliveries; until then they come from
     * the same purchase rows the supplier profiles show.
     */
    public function recentDeliveries(int $count = 3): Collection
    {
        $names = $this->supplierOptions();

        return SampleData::collect($this->purchaseRows())
            ->filter(fn ($row) => $row->reference !== null)
            ->sortByDesc('date')
            ->take($count)
            ->map(function ($row) use ($names) {
                $row->supplier = $names[$row->supplier_id];

                return $row;
            })
            ->values();
    }

    /**
     * Each product with every supplier's cost, cheapest first.
     * "Lowest" is the cheapest cost among active suppliers, since an inactive
     * supplier cannot be ordered from (all suppliers if none is active).
     *
     * @param  array{q?: ?string, category?: ?string}  $filters
     */
    public function priceComparison(array $filters = []): Collection
    {
        $suppliers = collect($this->supplierRows())->keyBy('id');
        $offers = collect($this->offerRows());

        return SampleData::collect($this->productRows())
            ->map(function (object $product) use ($offers, $suppliers) {
                $productOffers = $offers->where('product_id', $product->id)->sortBy('cost')->values();
                $orderable = $productOffers->filter(fn ($offer) => $suppliers[$offer['supplier_id']]['status'] === SupplierStatus::Active);
                $lowest = ($orderable->isNotEmpty() ? $orderable : $productOffers)->min('cost');

                $product->offers = SampleData::collect($productOffers->map(fn ($offer) => [
                    'supplier_id' => $offer['supplier_id'],
                    'supplier' => $suppliers[$offer['supplier_id']]['name'],
                    'supplier_status' => $suppliers[$offer['supplier_id']]['status'],
                    'payment_term' => $suppliers[$offer['supplier_id']]['payment_term'],
                    'cost' => $offer['cost'],
                    'last_purchased' => $offer['last_purchased'],
                    'is_lowest' => $offer['cost'] == $lowest && ($orderable->isEmpty() || $orderable->contains('supplier_id', $offer['supplier_id'])),
                    'difference' => $offer['cost'] - $lowest,
                ])->all());
                $product->lowest = $lowest;
                $product->highest = $productOffers->max('cost');

                return $product;
            })
            ->filter(fn ($product) => $product->offers->isNotEmpty())
            ->when($filters['q'] ?? null, fn ($rows, $q) => $rows->filter(fn ($p) => $this->matches($q, [
                $p->name, $p->part_no, ...$p->offers->pluck('supplier'),
            ])))
            ->when($filters['category'] ?? null, fn ($rows, $category) => $rows->where('category', $category))
            ->values();
    }

    /**
     * @return array<int, string> id => name
     */
    public function supplierOptions(): array
    {
        return collect($this->supplierRows())->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string> id => "name (part no.)"
     */
    public function productOptions(): array
    {
        return collect($this->productRows())->mapWithKeys(fn ($p) => [$p['id'] => "{$p['name']} ({$p['part_no']})"])->all();
    }

    /**
     * @return array<int, string>
     */
    public function categories(): array
    {
        return collect($this->productRows())->pluck('category')->unique()->sort()->values()->all();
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

    // ------------------------------------------------------------------
    // Sample rows (phase 1 only). Supplier names are fictional.
    // ------------------------------------------------------------------

    /**
     * @return array<int, array<string, mixed>>
     */
    private function supplierRows(): array
    {
        return [
            [
                'id' => 1, 'code' => 'SUP-A', 'name' => 'Northstar Lubricants Trading',
                'payment_term' => PaymentTerm::Immediate, 'status' => SupplierStatus::Active,
                'phone' => '0917-555-0142', 'email' => 'orders@northstar-lube.example',
                'address' => '112 Rizal Ave., Brgy. San Roque, Antipolo City', 'tin' => '008-214-556-000',
                'since' => '2019-03-01', 'notes' => 'Pays on delivery. Agent visits every Tuesday.',
                'agents' => [
                    ['name' => 'Ramon Dizon', 'role' => 'Sales agent', 'phone' => '0917-555-0188', 'messenger' => 'Ramon Dizon NLT', 'primary' => true],
                    ['name' => 'Liza Cortez', 'role' => 'Billing', 'phone' => '0918-555-0103', 'messenger' => null, 'primary' => false],
                ],
            ],
            [
                'id' => 2, 'code' => 'SUP-B', 'name' => 'Bayview Auto Parts Distributor',
                'payment_term' => PaymentTerm::Net30, 'status' => SupplierStatus::Active,
                'phone' => '(02) 8555-0164', 'email' => 'sales@bayview-parts.example',
                'address' => '48 E. Rodriguez Jr. Ave., Quezon City', 'tin' => '004-781-302-000',
                'since' => '2017-08-15', 'notes' => 'Orders by Messenger before 3 PM are delivered the next day.',
                'agents' => [
                    ['name' => 'Jerome Santos', 'role' => 'Sales agent', 'phone' => '0927-555-0119', 'messenger' => 'Jerome Santos', 'primary' => true],
                ],
            ],
            [
                'id' => 3, 'code' => 'SUP-C', 'name' => 'Southpoint Motorworks Supply',
                'payment_term' => PaymentTerm::Net60, 'status' => SupplierStatus::Active,
                'phone' => '0998-555-0137', 'email' => null,
                'address' => 'Km. 21 Ortigas Ave. Ext., Cainta, Rizal', 'tin' => '009-332-118-000',
                'since' => '2021-01-10', 'notes' => null,
                'agents' => [
                    ['name' => 'Aileen Ramos', 'role' => 'Sales agent', 'phone' => '0998-555-0150', 'messenger' => 'Aileen Ramos SMS', 'primary' => true],
                    ['name' => 'Paolo Villanueva', 'role' => 'Delivery coordinator', 'phone' => '0999-555-0171', 'messenger' => null, 'primary' => false],
                ],
            ],
            [
                'id' => 4, 'code' => 'SUP-D', 'name' => 'Kalayaan Tire & Battery Center',
                'payment_term' => PaymentTerm::Net90, 'status' => SupplierStatus::Active,
                'phone' => '0919-555-0126', 'email' => 'kalayaan.tirebattery@mail.example',
                'address' => '7 Sumulong Hwy., Marikina City', 'tin' => '006-559-410-000',
                'since' => '2022-06-20', 'notes' => 'Batteries are delivered charged; check voltage on receiving.',
                'agents' => [
                    ['name' => 'Noel Bautista', 'role' => 'Sales agent', 'phone' => '0919-555-0177', 'messenger' => 'Noel Bautista', 'primary' => true],
                ],
            ],
            [
                'id' => 5, 'code' => 'SUP-E', 'name' => 'Rizal Hardware & General Merchandise',
                'payment_term' => PaymentTerm::Net30, 'status' => SupplierStatus::Inactive,
                'phone' => '0916-555-0190', 'email' => null,
                'address' => 'P. Burgos St., Taytay, Rizal', 'tin' => null,
                'since' => '2018-11-05', 'notes' => 'Stopped carrying automotive items in October 2026.',
                'agents' => [],
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function productRows(): array
    {
        return [
            ['id' => 1, 'name' => 'Engine Oil 10W-40, 1 L', 'part_no' => 'EO-1040-1L', 'category' => 'Oils & Fluids', 'unit' => 'bottle'],
            ['id' => 2, 'name' => 'Oil Filter, Toyota Vios 2013–2022', 'part_no' => 'OF-90915', 'category' => 'Filters', 'unit' => 'pc'],
            ['id' => 3, 'name' => 'Brake Pads, Front, Mitsubishi Mirage', 'part_no' => 'BP-MM-F', 'category' => 'Brakes', 'unit' => 'set'],
            ['id' => 4, 'name' => 'Spark Plug, Iridium', 'part_no' => 'SP-IR-16', 'category' => 'Ignition', 'unit' => 'pc'],
            ['id' => 5, 'name' => 'Motorcycle Battery 12V 5Ah', 'part_no' => 'MB-12V5', 'category' => 'Batteries', 'unit' => 'pc'],
            ['id' => 6, 'name' => 'Car Battery NS40', 'part_no' => 'CB-NS40', 'category' => 'Batteries', 'unit' => 'pc'],
            ['id' => 7, 'name' => 'Wiper Blade, 18 in', 'part_no' => 'WB-18', 'category' => 'Accessories', 'unit' => 'pc'],
            ['id' => 8, 'name' => 'Coolant, Long Life, 4 L', 'part_no' => 'CL-LL-4L', 'category' => 'Oils & Fluids', 'unit' => 'gallon'],
            ['id' => 9, 'name' => 'Air Filter, Honda City 2014–2020', 'part_no' => 'AF-HC14', 'category' => 'Filters', 'unit' => 'pc'],
        ];
    }

    /**
     * Supplier cost per product (many-to-many product/supplier).
     *
     * @return array<int, array<string, mixed>>
     */
    private function offerRows(): array
    {
        return [
            ['supplier_id' => 1, 'product_id' => 1, 'cost' => 250.00, 'last_purchased' => '2026-12-05'],
            ['supplier_id' => 2, 'product_id' => 1, 'cost' => 235.00, 'last_purchased' => '2026-12-06'],
            ['supplier_id' => 3, 'product_id' => 1, 'cost' => 240.00, 'last_purchased' => '2026-12-01'],
            ['supplier_id' => 1, 'product_id' => 2, 'cost' => 180.00, 'last_purchased' => '2026-11-12'],
            ['supplier_id' => 2, 'product_id' => 2, 'cost' => 172.00, 'last_purchased' => '2026-12-06'],
            ['supplier_id' => 4, 'product_id' => 2, 'cost' => 185.00, 'last_purchased' => '2026-08-20'],
            ['supplier_id' => 2, 'product_id' => 3, 'cost' => 820.00, 'last_purchased' => '2026-11-14'],
            ['supplier_id' => 3, 'product_id' => 3, 'cost' => 790.00, 'last_purchased' => '2026-12-01'],
            ['supplier_id' => 1, 'product_id' => 4, 'cost' => 420.00, 'last_purchased' => '2026-12-05'],
            ['supplier_id' => 3, 'product_id' => 4, 'cost' => 435.00, 'last_purchased' => '2026-09-28'],
            ['supplier_id' => 2, 'product_id' => 5, 'cost' => 1210.00, 'last_purchased' => '2026-11-01'],
            ['supplier_id' => 4, 'product_id' => 5, 'cost' => 1150.00, 'last_purchased' => '2026-11-20'],
            ['supplier_id' => 3, 'product_id' => 6, 'cost' => 3520.00, 'last_purchased' => '2026-09-28'],
            ['supplier_id' => 4, 'product_id' => 6, 'cost' => 3450.00, 'last_purchased' => '2026-11-20'],
            ['supplier_id' => 2, 'product_id' => 7, 'cost' => 145.00, 'last_purchased' => '2026-11-14'],
            ['supplier_id' => 5, 'product_id' => 7, 'cost' => 150.00, 'last_purchased' => '2026-07-18'],
            ['supplier_id' => 1, 'product_id' => 8, 'cost' => 520.00, 'last_purchased' => '2026-11-12'],
            ['supplier_id' => 3, 'product_id' => 8, 'cost' => 505.00, 'last_purchased' => '2026-12-01'],
            ['supplier_id' => 3, 'product_id' => 9, 'cost' => 310.00, 'last_purchased' => '2026-12-01'],
        ];
    }

    /**
     * Supplier invoices for accepted deliveries. Status, paid and balance are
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
            ['id' => 1, 'invoice' => 'INV-B-8701', 'supplier_id' => 2, 'delivery_ref' => 'DR-0024', 'po_ref' => 'PO-0052',
                'invoice_date' => '2026-11-01', 'due_date' => '2026-12-01', 'amount' => 9400.00, 'payments' => []],
            ['id' => 2, 'invoice' => 'INV-D-0552', 'supplier_id' => 4, 'delivery_ref' => 'DR-0018', 'po_ref' => 'PO-0045',
                'invoice_date' => '2026-08-20', 'due_date' => '2026-11-18', 'amount' => 42750.00, 'payments' => [
                    $payment('PAY-0031', '2026-10-15', 20000.00, PaymentMethod::BankTransfer, 'BDO-77120394'),
                ]],
            ['id' => 3, 'invoice' => 'INV-B-8812', 'supplier_id' => 2, 'delivery_ref' => 'DR-0031', 'po_ref' => 'PO-0061',
                'invoice_date' => '2026-12-06', 'due_date' => '2027-01-05', 'amount' => 18960.00, 'payments' => []],
            ['id' => 4, 'invoice' => 'INV-C-3391', 'supplier_id' => 3, 'delivery_ref' => 'DR-0029', 'po_ref' => 'PO-0058',
                'invoice_date' => '2026-12-01', 'due_date' => '2027-01-30', 'amount' => 30400.00, 'payments' => [
                    $payment('PAY-0040', '2026-12-03', 5000.00, PaymentMethod::Check, 'MBTC 0045821'),
                ]],
            ['id' => 5, 'invoice' => 'INV-B-8790', 'supplier_id' => 2, 'delivery_ref' => 'DR-0027', 'po_ref' => 'PO-0056',
                'invoice_date' => '2026-11-14', 'due_date' => '2026-12-14', 'amount' => 12300.00, 'payments' => [
                    $payment('PAY-0039', '2026-12-02', 5000.00, PaymentMethod::BankTransfer, 'BDO-77120655', 'voided', 'Recorded against the wrong invoice.'),
                ]],
            ['id' => 6, 'invoice' => 'INV-A-1207', 'supplier_id' => 1, 'delivery_ref' => 'DR-0030', 'po_ref' => 'PO-0060',
                'invoice_date' => '2026-12-05', 'due_date' => '2026-12-05', 'amount' => 6000.00, 'payments' => [
                    $payment('PAY-0041', '2026-12-05', 6000.00, PaymentMethod::Cash, null),
                ]],
            ['id' => 7, 'invoice' => 'INV-C-3302', 'supplier_id' => 3, 'delivery_ref' => 'DR-0021', 'po_ref' => 'PO-0049',
                'invoice_date' => '2026-09-28', 'due_date' => '2026-11-27', 'amount' => 24800.00, 'payments' => [
                    $payment('PAY-0033', '2026-10-30', 10000.00, PaymentMethod::Check, 'MBTC 0045790'),
                    $payment('PAY-0037', '2026-11-25', 14800.00, PaymentMethod::BankTransfer, 'BDO-77120871'),
                ]],
            ['id' => 8, 'invoice' => 'INV-D-0601', 'supplier_id' => 4, 'delivery_ref' => 'DR-0028', 'po_ref' => 'PO-0057',
                'invoice_date' => '2026-11-20', 'due_date' => '2027-02-18', 'amount' => 55200.00, 'payments' => []],
            ['id' => 9, 'invoice' => 'INV-A-1188', 'supplier_id' => 1, 'delivery_ref' => 'DR-0026', 'po_ref' => 'PO-0055',
                'invoice_date' => '2026-11-12', 'due_date' => '2026-11-12', 'amount' => 4250.00, 'payments' => [
                    $payment('PAY-0035', '2026-11-12', 4250.00, PaymentMethod::Cash, null),
                ]],
        ];
    }

    /**
     * Recent purchase orders and deliveries per supplier (read-only here;
     * the Purchasing module owns them).
     *
     * @return array<int, array<string, mixed>>
     */
    private function purchaseRows(): array
    {
        return [
            ['supplier_id' => 2, 'po_ref' => 'PO-0062', 'reference' => null, 'date' => '2026-12-07', 'items' => 6, 'accepted' => 0, 'rejected' => 0, 'amount' => 14720.00, 'status' => 'Awaiting delivery', 'variant' => 'secondary'],
            ['supplier_id' => 2, 'po_ref' => 'PO-0061', 'reference' => 'DR-0031', 'date' => '2026-12-06', 'items' => 28, 'accepted' => 28, 'rejected' => 0, 'amount' => 18960.00, 'status' => 'Delivered', 'variant' => 'success'],
            ['supplier_id' => 1, 'po_ref' => 'PO-0060', 'reference' => 'DR-0030', 'date' => '2026-12-05', 'items' => 13, 'accepted' => 12, 'rejected' => 1, 'amount' => 6000.00, 'status' => 'Delivered with rejects', 'variant' => 'danger'],
            ['supplier_id' => 3, 'po_ref' => 'PO-0058', 'reference' => 'DR-0029', 'date' => '2026-12-01', 'items' => 42, 'accepted' => 40, 'rejected' => 2, 'amount' => 30400.00, 'status' => 'Delivered with rejects', 'variant' => 'danger'],
            ['supplier_id' => 4, 'po_ref' => 'PO-0057', 'reference' => 'DR-0028', 'date' => '2026-11-20', 'items' => 30, 'accepted' => 30, 'rejected' => 0, 'amount' => 55200.00, 'status' => 'Partially delivered', 'variant' => 'warning'],
            ['supplier_id' => 2, 'po_ref' => 'PO-0056', 'reference' => 'DR-0027', 'date' => '2026-11-14', 'items' => 20, 'accepted' => 20, 'rejected' => 0, 'amount' => 12300.00, 'status' => 'Delivered', 'variant' => 'success'],
            ['supplier_id' => 1, 'po_ref' => 'PO-0055', 'reference' => 'DR-0026', 'date' => '2026-11-12', 'items' => 10, 'accepted' => 10, 'rejected' => 0, 'amount' => 4250.00, 'status' => 'Delivered', 'variant' => 'success'],
            ['supplier_id' => 2, 'po_ref' => 'PO-0052', 'reference' => 'DR-0024', 'date' => '2026-11-01', 'items' => 16, 'accepted' => 16, 'rejected' => 0, 'amount' => 9400.00, 'status' => 'Delivered', 'variant' => 'success'],
            ['supplier_id' => 3, 'po_ref' => 'PO-0049', 'reference' => 'DR-0021', 'date' => '2026-09-28', 'items' => 22, 'accepted' => 22, 'rejected' => 0, 'amount' => 24800.00, 'status' => 'Delivered', 'variant' => 'success'],
            ['supplier_id' => 4, 'po_ref' => 'PO-0045', 'reference' => 'DR-0018', 'date' => '2026-08-20', 'items' => 25, 'accepted' => 25, 'rejected' => 0, 'amount' => 42750.00, 'status' => 'Delivered', 'variant' => 'success'],
        ];
    }
}
