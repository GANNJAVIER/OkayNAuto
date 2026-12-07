<?php

namespace App\Http\Controllers\Sales;

use App\Http\Controllers\Controller;
use App\Services\Sales\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Customer returns and exchanges. Only sellable items are restocked.
 */
class SalesReturnController extends Controller
{
    public function index(SaleService $sales): View
    {
        return view('sales.returns.index', ['returns' => $sales->returns()]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('sales.returns.index');
    }
}
