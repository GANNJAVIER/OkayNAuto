<?php

namespace App\Http\Controllers\Billing;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Services\Billing\CustomerService;
use App\Services\Billing\PaymentService;
use App\Support\Format;
use App\Support\Pages;
use App\Support\SampleData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments) {}

    public function index(Request $request): View
    {
        $payments = $this->payments->list($request->only('q', 'method', 'from', 'to'));

        return view('billing.payments.index', [
            'payments' => Pages::of($payments),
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

    public function store(Request $request, CustomerService $customers): RedirectResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', Rule::in(array_keys($customers->options()))],
            'date' => ['required', 'date', 'before_or_equal:'.SampleData::TODAY],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:10000000'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference_no' => ['nullable', 'required_unless:method,cash', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'customer_id.required' => 'Choose the customer who paid.',
            'date.before_or_equal' => 'The payment date cannot be in the future.',
            'reference_no.required_unless' => 'Enter the check or transfer number.',
        ], ['reference_no' => 'check or transfer number']);

        return $this->pending('billing.payments.index')
            ->with('success', 'Payment of '.Format::money($data['amount']).' recorded for '.$customers->options()[$data['customer_id']].'.');
    }

    public function show(int $payment): View
    {
        return view('billing.payments.show', [
            'payment' => $this->payments->find($payment),
        ]);
    }
}
