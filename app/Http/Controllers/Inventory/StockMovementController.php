<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Services\Inventory\ProductService;
use App\Services\Inventory\StockMovementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function store(): RedirectResponse
    {
        return $this->pending('inventory.movements.index');
    }
}
