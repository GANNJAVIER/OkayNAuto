<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\CustomerService;
use App\Services\Billing\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function index(Request $request): View
    {
        $payments = $this->payments->list($request->only('q', 'method', 'from', 'to'));

        return view('billing.payments.index', [
            'payments' => $payments,
            'summary' => $this->payments->summary($payments),
        ]);
    }

    public function create(Request $request, CustomerService $customers): View
    {
        $customerId = $request->integer('customer') ?: null;
        $customer = $customerId && array_key_exists($customerId, $customers->options()) ? $customers->find($customerId) : null;

        return view('billing.payments.create', [
            'customers' => $customers->options(),
            'customer' => $customer,
            'openReceipts' => $customer ? $this->payments->openReceipts($customer->id) : collect(),
        ]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('billing.payments.index');
    }

    public function show(int $payment): View
    {
        return view('billing.payments.show', [
            'payment' => $this->payments->find($payment),
        ]);
    }
}
