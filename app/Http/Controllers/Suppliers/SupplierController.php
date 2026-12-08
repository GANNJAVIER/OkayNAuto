<?php

namespace App\Http\Controllers\Suppliers;

use App\Enums\PaymentTerm;
use App\Enums\SupplierStatus;
use App\Http\Controllers\Controller;
use App\Services\Suppliers\SupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Supplier profiles and agents.
 *
 * Phase 1: write actions validate the form (so the error states can be
 * reviewed) and then answer with pending(); nothing is saved.
 * List pages accept ?preview=empty|error to show those states.
 */
class SupplierController extends Controller
{
    public function __construct(private SupplierService $suppliers) {}

    public function index(Request $request): View
    {
        $filters = $request->only(['q', 'term', 'status']);
        $preview = $request->query('preview');
        $all = $this->suppliers->suppliers();

        return view('suppliers.index', [
            'suppliers' => $preview === 'empty' ? collect() : $this->suppliers->suppliers($filters),
            'filtered' => array_filter($filters) !== [],
            'loadError' => $preview === 'error',
            'stats' => [
                'active' => $all->where('status', SupplierStatus::Active)->count(),
                'inactive' => $all->where('status', SupplierStatus::Inactive)->count(),
                'balance' => $all->sum('balance'),
                'overdue' => $all->sum('overdue'),
                'overdue_suppliers' => $all->where('overdue', '>', 0)->count(),
                'products' => $this->suppliers->priceComparison()->count(),
            ],
        ]);
    }

    public function create(): View
    {
        return view('suppliers.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules(), [], $this->attributes());

        return $this->pending('suppliers.index')
            ->with('success', "Supplier \"{$data['name']}\" added.");
    }

    public function show(int $supplier): View
    {
        return view('suppliers.show', [
            'supplier' => $this->findOrFail($supplier),
            'productOptions' => $this->suppliers->productOptions(),
        ]);
    }

    public function edit(int $supplier): View
    {
        return view('suppliers.edit', ['supplier' => $this->findOrFail($supplier)]);
    }

    public function update(Request $request, int $supplier): RedirectResponse
    {
        $this->findOrFail($supplier);
        $data = $request->validate($this->rules(), [], $this->attributes());

        return $this->pending('suppliers.show', [$supplier])
            ->with('success', "Changes to \"{$data['name']}\" saved.");
    }

    /**
     * Deactivate or reactivate. Suppliers are never deleted: their
     * purchase and payment history must stay.
     */
    public function updateStatus(int $supplier): RedirectResponse
    {
        $record = $this->findOrFail($supplier);
        $next = $record->status === SupplierStatus::Active ? 'deactivated' : 'reactivated';

        return $this->pending('suppliers.show', [$supplier])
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
            'name' => ['required', 'string', 'max:120'],
            'payment_term' => ['required', Rule::enum(PaymentTerm::class)],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:120'],
            'address' => ['nullable', 'string', 'max:255'],
            'tin' => ['nullable', 'regex:/^\d{3}-\d{3}-\d{3}-\d{3,5}$/'],
            'notes' => ['nullable', 'string', 'max:500'],
            'agents' => ['array'],
            'agents.*.name' => ['required_with:agents.*.phone,agents.*.messenger', 'nullable', 'string', 'max:80'],
            'agents.*.role' => ['nullable', 'string', 'max:60'],
            'agents.*.phone' => ['nullable', 'string', 'max:30'],
            'agents.*.messenger' => ['nullable', 'string', 'max:80'],
            'primary_agent' => ['nullable', 'integer'],
        ];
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
