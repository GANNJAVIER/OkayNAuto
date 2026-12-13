<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockMovementService;
use App\Support\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockMovementController extends Controller
{
    public function __construct(
        private StockMovementService $movements,
        private ProductService $products,
    ) {}

    public function index(Request $request): View
    {
        $movements = $this->movements->list($request->only('q', 'type', 'from', 'to'));

        return view('inventory.movements.index', [
            'movements' => Pages::of($movements),
            'summary' => $this->movements->summary($movements),
            'nextAdjustment' => $this->movements->nextAdjustmentNumber(),
            'products' => $this->products->list()->mapWithKeys(fn ($p) => [$p->id => "{$p->name} ({$p->sku})"]),
        ]);
    }

    /**
     * Manual stock adjustment (damaged, lost or found items). Deliveries,
     * sales and returns record their own movements in their modules, so
     * Inventory records only adjustments: a quantity to add (positive) or
     * remove (negative), never taking stock below zero.
     */
    public function store(Request $request): RedirectResponse
    {
        $products = $this->products->list()->keyBy('id');

        $data = $request->validate([
            'product_id' => ['required', Rule::in($products->keys()->all())],
            'quantity' => ['required', 'integer', 'not_in:0', 'min:-100000', 'max:100000'],
            'notes' => ['required', 'string', 'max:255'],
        ], [
            'product_id.required' => 'Choose a product.',
            'quantity.not_in' => 'The quantity cannot be zero.',
            'notes.required' => 'Give the reason the stock changed.',
        ], ['product_id' => 'product', 'notes' => 'reason']);

        $product = $products[$data['product_id']];
        $change = (int) $data['quantity'];

        if ($product->stock + $change < 0) {
            throw ValidationException::withMessages(['quantity' => "Only {$product->stock} {$product->unit} of {$product->name} in stock."]);
        }

        // The ledger checks the stock again under a lock, in case it changed meanwhile.
        $saved = $this->movements->adjust($product->id, $change, trim($data['notes']));

        return redirect()->route('inventory.movements.index')
            ->with('success', "{$saved['reference']}: ".sprintf('%+d', $change)." {$product->name} ({$saved['before']} → {$saved['after']}).");
    }
}
