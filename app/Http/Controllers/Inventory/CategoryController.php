<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Services\Inventory\ProductService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(ProductService $products): View
    {
        return view('inventory.categories.index', ['categories' => $products->categories()]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('inventory.categories.index');
    }
}
