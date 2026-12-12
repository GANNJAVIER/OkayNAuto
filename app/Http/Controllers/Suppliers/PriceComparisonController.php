<?php

namespace App\Http\Controllers\Suppliers;

use App\Http\Controllers\Controller;
use App\Services\Suppliers\SupplierCostService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Purchase cost of each product across suppliers, cheapest first.
 */
class PriceComparisonController extends Controller
{
    public function __invoke(Request $request, SupplierCostService $suppliers): View
    {
        $filters = $request->only(['q', 'category']);
        $preview = $request->query('preview');

        return view('suppliers.comparison.index', [
            'products' => $preview === 'empty' ? collect() : $suppliers->priceComparison($filters),
            'categories' => $suppliers->categories(),
            'filtered' => array_filter($filters) !== [],
            'loadError' => $preview === 'error',
        ]);
    }
}
