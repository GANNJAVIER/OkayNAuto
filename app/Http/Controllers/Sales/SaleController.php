<?php

namespace App\Http\Controllers\Sales;

use App\Enums\PaymentType;
use App\Http\Controllers\Controller;
use App\Services\Billing\CustomerService;
use App\Services\Inventory\ProductService;
use App\Services\Sales\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class SaleController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function index(): View
    {
        return view('sales.index', ['sales' => $this->sales->all()]);
    }

    /**
     * Point-of-sale screen.
     */
    public function create(ProductService $products, CustomerService $customers): View
    {
        return view('sales.create', [
            'products' => $products->all(),
            'customers' => $customers->all(),
            'paymentTypes' => PaymentType::cases(),
        ]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('sales.create');
    }

    public function show(int $sale): View
    {
        return view('sales.show', ['sale' => $this->sales->find($sale)]);
    }

    public function cancel(int $sale): RedirectResponse
    {
        return $this->pending('sales.show', [$sale]);
    }
}
