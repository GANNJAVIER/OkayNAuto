<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Services\Inventory\CategoryService;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockMovementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(
        private ProductService $products,
        private CategoryService $categories,
        private StockMovementService $movements,
    ) {}

    public function index(Request $request): View
    {
        return view('inventory.products.index', [
            'products' => $this->products->list($request->only('q', 'category', 'status')),
            'summary' => $this->products->summary(),
            'categories' => $this->categories->names(),
        ]);
    }

    public function show(int $product): View
    {
        return view('inventory.products.show', [
            'product' => $this->products->find($product),
            'movements' => $this->movements->forProduct($product),
            'priceHistory' => $this->products->priceHistory($product),
        ]);
    }

    public function edit(int $product): View
    {
        return view('inventory.products.edit', [
            'product' => $this->products->find($product),
            'categories' => $this->categories->names(),
            'markupRates' => $this->products->markupRates(),
        ]);
    }

    public function update(Request $request, int $product): RedirectResponse
    {
        $this->products->find($product); // 404 if unknown
        $otherSkus = $this->products->list()->where('id', '!=', $product)->pluck('sku')->map(fn ($sku) => mb_strtolower($sku))->all();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'sku' => ['required', 'string', 'max:40', function ($attribute, $value, $fail) use ($otherSkus) {
                if (in_array(mb_strtolower(trim($value)), $otherSkus, true)) {
                    $fail('Another product already uses this SKU.');
                }
            }],
            'category' => ['required', Rule::in(array_keys($this->categories->names()))],
            'brand' => ['nullable', 'string', 'max:60'],
            'unit' => ['required', 'string', 'max:20'],
            'cost' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'markup' => ['required', Rule::in(array_keys($this->products->markupRates()))],
        ], [], ['sku' => 'SKU']);

        return $this->pending('inventory.products.show', ['product' => $product])
            ->with('success', "{$data['name']} updated.");
    }
}
