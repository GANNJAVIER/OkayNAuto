<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\CustomerPaymentService;
use App\Services\Billing\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CustomerPaymentController extends Controller
{
    public function index(CustomerPaymentService $payments, CustomerService $customers): View
    {
        return view('billing.payments.index', [
            'payments' => $payments->all(),
            'customers' => $customers->all(),
            'methods' => $payments->methods(),
        ]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('billing.payments.index');
    }
}
