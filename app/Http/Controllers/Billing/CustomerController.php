<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(private CustomerService $customers) {}

    public function index(Request $request): View
    {
        return view('billing.customers.index', [
            'customers' => $this->customers->list($request->only('q', 'status')),
            'summary' => $this->customers->summary(),
        ]);
    }

    public function create(): View
    {
        return view('billing.customers.create', ['customer' => null]);
    }

    public function store(): RedirectResponse
    {
        return $this->pending('billing.customers.index');
    }

    public function show(int $customer): View
    {
        return view('billing.customers.show', [
            'customer' => $this->customers->find($customer),
        ]);
    }

    public function edit(int $customer): View
    {
        return view('billing.customers.edit', [
            'customer' => $this->customers->find($customer),
        ]);
    }

    public function update(int $customer): RedirectResponse
    {
        return $this->pending('billing.customers.show', ['customer' => $customer]);
    }

    /**
     * Owner lets a customer on credit hold buy on credit once more.
     */
    public function creditException(int $customer): RedirectResponse
    {
        return $this->pending('billing.customers.show', ['customer' => $customer]);
    }
}
