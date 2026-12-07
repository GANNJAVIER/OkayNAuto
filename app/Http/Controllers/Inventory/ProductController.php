<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Services\Inventory\ProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private ProductService $products) {}

    public function index(): View
    {
        return view('inventory.products.index', [
            'products' => $this->products->all(),
            'categories' => $this->products->categories(),
            'lowStockThreshold' => ProductService::DEFAULT_LOW_STOCK_THRESHOLD,
        ]);
    }

    public function create(): View
    {
        return view('inventory.products.create', [
            'categories' => $this->products->categories(),
            'units' => $this->products->units(),
        ]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('inventory.products.index');
    }

    public function show(int $product): View
    {
        return view('inventory.products.show', ['product' => $this->products->find($product)]);
    }

    public function edit(int $product): View
    {
        return view('inventory.products.edit', [
            'product' => $this->products->find($product),
            'categories' => $this->products->categories(),
            'units' => $this->products->units(),
        ]);
    }

    public function update(int $product): RedirectResponse
    {
        return $this->pending('inventory.products.show', [$product]);
    }
}
