<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Services\Purchasing\PurchaseOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Receiving deliveries against purchase orders. Accepted quantities are
 * stocked-in; rejected (damaged/incorrect) quantities are excluded.
 */
class DeliveryController extends Controller
{
    public function __construct(private PurchaseOrderService $orders) {}

    public function index(): View
    {
        return view('purchasing.deliveries.index', ['deliveries' => $this->orders->deliveries()]);
    }

    public function create(): View
    {
        return view('purchasing.deliveries.create', [
            'order' => $this->orders->find((int) request('order', 32)),
            'openOrders' => $this->orders->all(),
        ]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('purchasing.deliveries.index');
    }
}
