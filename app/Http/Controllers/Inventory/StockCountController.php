<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StockCountController extends Controller
{
    public function index(StockService $stock): View
    {
        return view('inventory.counts.index', ['counts' => $stock->counts()]);
    }

    public function create(ProductService $products): View
    {
        return view('inventory.counts.create', ['products' => $products->all()]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('inventory.counts.index');
    }
}
