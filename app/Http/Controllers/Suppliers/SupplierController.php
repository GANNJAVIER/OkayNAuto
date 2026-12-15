<?php

namespace App\Http\Controllers\Suppliers;

use App\Enums\PaymentTerm;
use App\Enums\SupplierStatus;
use App\Http\Controllers\Controller;
use App\Support\Pages;
use App\Services\Purchasing\PurchaseService;
use App\Services\Suppliers\SupplierCostService;
use App\Services\Suppliers\SupplierService;
use App\Support\Input;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Supplier profiles and agents.
 *
 * Saved in PostgreSQL (backend phase 1), each change in the audit trail.
 * List pages accept ?preview=empty|error to show those states.
 */
class SupplierController extends Controller
{
    public function __construct(
        private SupplierService $suppliers,
        private SupplierCostService $costs,
        private PurchaseService $purchasing,
    ) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'term', 'status']);
        $preview = $request->query('preview');
        $all = $this->suppliers->suppliers();
        $counts = $this->costs->productCounts();
        $rows = $preview === 'empty' ? collect() : $this->suppliers->suppliers($filters);
        $rows->each(fn ($s) => $s->products_count = $counts[$s->id] ?? 0);

        return view('suppliers.index', [
            'suppliers' => Pages::of($rows),
            'filtered' => array_filter($filters) !== [],
            'loadError' => $preview === 'error',
            'stats' => [
                'active' => $all->where('status', SupplierStatus::Active)->count(),
                'inactive' => $all->where('status', SupplierStatus::Inactive)->count(),
                'balance' => $all->sum('balance'),
                'overdue' => $all->sum('overdue'),
                'overdue_suppliers' => $all->where('overdue', '>', 0)->count(),
                'products' => $this->costs->costsByProduct()->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('suppliers.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $this->dropBlankAgents($request);
        $data = $request->validate($this->rules(), $this->messages(), $this->attributes());

        $id = $this->suppliers->create($data);

        return redirect()->route('suppliers.show', [$id])
            ->with('success', "Supplier \"{$data['name']}\" added.");
    }

    public function show(int $supplier): View
    {
        $record = $this->findOrFail($supplier);
        $record->products = $this->costs->supplierProducts($supplier);
        $record->purchases = $this->purchasing->supplierHistory($supplier);

        return view('suppliers.show', [
            'supplier' => $record,
            'productPage' => Pages::of($record->products, pageName: 'products', fragment: 'products'),
            'invoicePage' => Pages::of($record->payables, pageName: 'invoices', fragment: 'invoices'),
            'paymentPage' => Pages::of($record->payments, pageName: 'payments', fragment: 'payments'),
            'purchasePage' => Pages::of($record->purchases, pageName: 'purchases', fragment: 'purchases'),
            // Only products this supplier does not sell yet can be added.
            'productOptions' => array_diff_key(
                $this->suppliers->productOptions(),
                $record->products->pluck('product_id')->flip()->all(),
            ),
        ]);
    }

    public function edit(int $supplier): View
    {
        return view('suppliers.edit', ['supplier' => $this->findOrFail($supplier)]);
    }

    public function update(Request $request, int $supplier): RedirectResponse
    {
        $this->findOrFail($supplier);
        $this->dropBlankAgents($request);
        $data = $request->validate($this->rules(), $this->messages(), $this->attributes());

        $this->suppliers->update($supplier, $data);

        return redirect()->route('suppliers.show', [$supplier])
            ->with('success', "Changes to \"{$data['name']}\" saved.");
    }

    /**
     * Deactivate or reactivate. Suppliers are never deleted: their
     * purchase and payment history must stay.
     */
    public function updateStatus(int $supplier): RedirectResponse
    {
        $record = $this->findOrFail($supplier);
        $next = $this->suppliers->toggleStatus($supplier) === SupplierStatus::Active ? 'reactivated' : 'deactivated';

        return redirect()->route('suppliers.show', [$supplier])
            ->with('success', "{$record->name} {$next}.");
    }

    private function findOrFail(int $id): object
    {
        return $this->suppliers->find($id) ?? abort(404, 'Supplier not found.');
    }

    /**
     * @return array<string, mixed>
     */
    private function rules(): array
    {
        return [
            'name' => Input::businessName(),
            'payment_term' => ['required', Rule::enum(PaymentTerm::class)],
            'phone' => Input::phone(required: true),
            'email' => Input::email(),
            'address' => ['nullable', 'string', 'max:255'],
            'tin' => Input::tin(),
            'notes' => ['nullable', 'string', 'max:500'],
            'agents' => ['array'],
            'agents.*.name' => ['required_with:agents.*.phone,agents.*.messenger', ...Input::person()],
            'agents.*.role' => ['nullable', 'string', 'max:60'],
            'agents.*.phone' => Input::phone(),
            'agents.*.messenger' => ['nullable', 'string', 'max:80'],
            'primary_agent' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ];
    }

    /**
     * Agent rows left empty (only the pre-filled role) are ignored rather
     * than saved as nameless agents. Keys are kept so errors match the rows.
     */
    private function dropBlankAgents(Request $request): void
    {
        Input::prepare($request, phones: ['phone', 'agents.*.phone'], tins: ['tin'], emails: ['email']);
        $agents = array_filter(
            (array) $request->input('agents', []),
            fn ($agent) => is_array($agent) && collect($agent)->only(['name', 'phone', 'messenger'])->filter(fn ($v) => trim((string) $v) !== '')->isNotEmpty(),
        );

        $request->merge(['agents' => $agents]);
    }

    /**
     * @return array<string, string>
     */
    private function messages(): array
    {
        return Input::messages(phones: ['phone', 'agents.*.phone'], people: ['agents.*.name']);
    }

    /**
     * @return array<string, string>
     */
    private function attributes(): array
    {
        return [
            'payment_term' => 'payment terms',
            'tin' => 'TIN',
            'agents.*.name' => 'agent name',
            'agents.*.phone' => 'agent phone',
        ];
    }
}
