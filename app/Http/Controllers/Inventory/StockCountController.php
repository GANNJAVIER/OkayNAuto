<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Services\Inventory\CategoryService;
use App\Services\Inventory\StockCountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockCountController extends Controller
{
    public function __construct(private StockCountService $counts) {}

    public function index(): View
    {
        return view('inventory.counts.index', [
            'counts' => $this->counts->list(),
            'summary' => $this->counts->summary(),
        ]);
    }

    public function create(Request $request, CategoryService $categories): View
    {
        return view('inventory.counts.create', [
            'products' => $this->counts->sheet($request->query('category')),
            'categories' => $categories->names(),
        ]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('inventory.counts.index');
    }

    public function show(int $count): View
    {
        return view('inventory.counts.show', [
            'count' => $this->counts->find($count),
        ]);
    }
}
