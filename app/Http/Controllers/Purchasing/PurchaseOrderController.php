<?php

namespace App\Http\Controllers\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Services\Purchasing\PurchaseService;
use App\Services\Purchasing\SupplierReturnService;
use App\Services\Suppliers\SupplierCostService;
use App\Services\Suppliers\SupplierService;
use App\Support\Format;
use App\Support\SampleData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Purchase orders: list, new order, details, and cancelling or closing an
 * order. Write actions validate, then answer with pending() until the
 * backend phase.
 */
class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseService $purchasing) {}

    public function index(Request $request, SupplierService $suppliers): View
    {
        $filters = $request->only(['q', 'status', 'supplier']);
        $preview = $request->query('preview');

        return view('purchasing.orders.index', [
            'orders' => $preview === 'empty' ? collect() : $this->purchasing->orders($filters),
            'summary' => $this->purchasing->orderSummary(),
            'suppliers' => $suppliers->supplierOptions(),
            'filtered' => array_filter($filters) !== [],
            'loadError' => $preview === 'error',
        ]);
    }

    /**
     * New order. ?supplier= picks the supplier and ?product[]= adds lines
     * (from a supplier profile or the dashboard's low-stock list).
     */
    public function create(Request $request, SupplierCostService $costCatalog): View
    {
        $catalog = $this->purchasing->catalog()->keyBy('id');
        $suppliers = $this->purchasing->activeSuppliers();
        $costs = $costCatalog->costsBySupplier();
        $supplier = $request->integer('supplier');

        $lines = collect(old('lines', collect((array) $request->query('product'))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $catalog->has($id))
            ->unique()
            ->map(fn ($id) => ['product_id' => $id, 'quantity' => 1, 'unit_cost' => $costs[$supplier][$id] ?? $catalog[$id]->cost])
            ->values()
            ->all()));

        return view('purchasing.orders.create', [
            'number' => $this->purchasing->nextOrderNumber(),
            'suppliers' => $suppliers,
            'selectedSupplier' => array_key_exists($supplier, $suppliers) ? $supplier : null,
            'catalog' => $catalog->values(),
            'supplierCosts' => $costs,
            'lines' => $lines->map(fn ($line) => (object) ($line + ['product' => $catalog[(int) ($line['product_id'] ?? 0)] ?? null]))
                ->filter(fn ($line) => $line->product)
                ->values(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $suppliers = $this->purchasing->activeSuppliers();
        $catalog = $this->purchasing->catalog()->keyBy('id');

        $data = $request->validate([
            'supplier_id' => ['required', Rule::in(array_keys($suppliers))],
            'expected' => ['nullable', 'date', 'after_or_equal:'.SampleData::TODAY],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.product_id' => ['required', 'distinct', Rule::in($catalog->keys()->all())],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:9999'],
            'lines.*.unit_cost' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
        ], [
            'supplier_id.required' => 'Choose the supplier.',
            'supplier_id.in' => 'Choose an active supplier.',
            'lines.required' => 'Add at least one product.',
            'lines.*.product_id.distinct' => 'Each product can be on the order only once; change its quantity instead.',
            'expected.after_or_equal' => 'The expected delivery date cannot be in the past.',
        ], [
            'lines.*.quantity' => 'quantity', 'lines.*.unit_cost' => 'unit cost', 'expected' => 'expected delivery date',
        ]);

        $total = collect($data['lines'])->sum(fn ($line) => $line['quantity'] * $line['unit_cost']);

        return $this->pending('purchasing.orders.index')
            ->with('success', $this->purchasing->nextOrderNumber().' for '.Format::money($total).' prepared for '.$suppliers[$data['supplier_id']].'.');
    }

    public function show(int $order, SupplierReturnService $returns): View
    {
        $found = $this->purchasing->findOrder($order) ?? abort(404);

        return view('purchasing.orders.show', [
            'order' => $found,
            'returns' => $returns->list()->where('order_id', $found->id)->values(),
        ]);
    }

    /**
     * Owner cancels an order that has not arrived, or closes the rest of one
     * that arrived in part. The order is kept; the reason is recorded.
     */
    public function cancel(Request $request, int $order): RedirectResponse
    {
        $found = $this->purchasing->findOrder($order) ?? abort(404);

        if (! $found->status->isOpen()) {
            return back()->with('error', "{$found->number} is {$found->status->label()}: there is nothing left to cancel.");
        }

        $request->validate(['reason' => ['required', 'string', 'max:255']], [
            'reason.required' => 'Give the reason, for example what the supplier said.',
        ]);

        $what = $found->status === PurchaseOrderStatus::Ordered
            ? "{$found->number} cancelled."
            : "The {$found->outstanding_qty} items still outstanding on {$found->number} were closed.";

        return $this->pending('purchasing.orders.show', [$found->id])->with('success', $what);
    }
}
