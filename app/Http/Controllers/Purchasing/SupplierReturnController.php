<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Services\Purchasing\PurchaseOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SupplierReturnController extends Controller
{
    public function index(PurchaseOrderService $orders): View
    {
        return view('purchasing.returns.index', ['returns' => $orders->returns()]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('purchasing.returns.index');
    }
}
