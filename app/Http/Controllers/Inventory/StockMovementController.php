<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\StockMovementType;
use App\Http\Controllers\Controller;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class StockMovementController extends Controller
{
    public function index(StockService $stock, ProductService $products): View
    {
        return view('inventory.movements.index', [
            'movements' => $stock->movements(),
            'products' => $products->all(),
            'types' => StockMovementType::cases(),
        ]);
    }

    /**
     * Manual stock adjustment (requires owner approval later).
     */
    public function store(): RedirectResponse
    {
        return $this->pending('inventory.movements.index');
    }
}
