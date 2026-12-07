<?php

namespace App\Http\Controllers\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Http\Controllers\Controller;
use App\Services\Inventory\ProductService;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Supplier\SupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseOrderService $orders) {}

    public function index(): View
    {
        return view('purchasing.orders.index', [
            'orders' => $this->orders->all(),
            'statuses' => PurchaseOrderStatus::cases(),
        ]);
    }

    public function create(SupplierService $suppliers, ProductService $products): View
    {
        return view('purchasing.orders.create', [
            'suppliers' => $suppliers->all(),
            'products' => $products->all(),
        ]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('purchasing.orders.index');
    }

    public function show(int $order): View
    {
        return view('purchasing.orders.show', ['order' => $this->orders->find($order)]);
    }
}
