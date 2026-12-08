<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Services\Inventory\CategoryService;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockMovementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function update(int $product): RedirectResponse
    {
        return $this->pending('inventory.products.show', ['product' => $product]);
    }
}
