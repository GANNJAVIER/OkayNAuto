<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\MovementType;
use App\Http\Controllers\Controller;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockMovementService;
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
            'movements' => $movements,
            'summary' => $this->movements->summary($movements),
            'products' => $this->products->list()->mapWithKeys(fn ($p) => [$p->id => "{$p->name} ({$p->sku})"]),
        ]);
    }

    /**
     * Manual movement. Stock in and stock out take a positive quantity; an
     * adjustment can be negative. Nothing may take stock below zero.
     */
    public function store(Request $request): RedirectResponse
    {
        $products = $this->products->list()->keyBy('id');

        $data = $request->validate([
            'product_id' => ['required', Rule::in($products->keys()->all())],
            'type' => ['required', Rule::enum(MovementType::class)],
            'quantity' => ['required', 'integer', 'not_in:0', 'min:-100000', 'max:100000'],
            'reference' => ['nullable', 'string', 'max:20'],
            'notes' => ['required', 'string', 'max:255'],
        ], [
            'product_id.required' => 'Choose a product.',
            'quantity.not_in' => 'The quantity cannot be zero.',
            'notes.required' => 'Give the reason the stock changed.',
        ], ['product_id' => 'product', 'notes' => 'reason']);

        $type = MovementType::from($data['type']);
        $product = $products[$data['product_id']];
        $change = $type === MovementType::StockOut ? -abs($data['quantity']) : $data['quantity'];

        if ($type !== MovementType::Adjustment && $data['quantity'] < 0) {
            throw ValidationException::withMessages(['quantity' => 'Use a positive quantity. Only an adjustment can be negative.']);
        }
        if ($product->stock + $change < 0) {
            throw ValidationException::withMessages(['quantity' => "Only {$product->stock} {$product->unit} of {$product->name} in stock."]);
        }

        return $this->pending('inventory.movements.index')
            ->with('success', "{$type->label()} of {$data['quantity']} recorded for {$product->name}.");
    }
}
