<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(private CustomerService $customers) {}

    public function index(): View
    {
        return view('billing.customers.index', ['customers' => $this->customers->all()]);
    }

    public function create(): View
    {
        return view('billing.customers.create');
    }

    public function store(): RedirectResponse
    {
        return $this->pending('billing.customers.index');
    }

    public function show(int $customer): View
    {
        return view('billing.customers.show', ['customer' => $this->customers->find($customer)]);
    }

    public function edit(int $customer): View
    {
        return view('billing.customers.edit', ['customer' => $this->customers->find($customer)]);
    }

    public function update(int $customer): RedirectResponse
    {
        return $this->pending('billing.customers.show', [$customer]);
    }
}
