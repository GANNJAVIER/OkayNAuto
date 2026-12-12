<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use App\Services\Billing\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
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

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        return $this->pending('billing.customers.index')
            ->with('success', "{$data['name']} added as a trusted customer.");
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

    public function update(Request $request, int $customer): RedirectResponse
    {
        $this->customers->find($customer); // 404 if unknown
        $data = $this->validated($request, $customer);

        return $this->pending('billing.customers.show', ['customer' => $customer])
            ->with('success', "{$data['name']} updated.");
    }

    /**
     * Owner lets a customer on credit hold buy on credit once more.
     */
    public function creditException(int $customer): RedirectResponse
    {
        $found = $this->customers->find($customer);

        if (! $found->credit_hold) {
            return back()->with('error', "{$found->name} is not on credit hold, so no exception is needed.");
        }

        return $this->pending('billing.customers.show', ['customer' => $customer]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?int $except = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'contact_person' => ['nullable', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'credit_limit' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'owner_approved' => ['accepted'],
        ], [
            'owner_approved.accepted' => 'Only customers the owner has approved can buy on credit.',
        ]);

        $taken = collect($this->customers->options())
            ->except($except)
            ->contains(fn ($name) => mb_strtolower($name) === mb_strtolower(trim($data['name'])));

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'A customer with this name already exists.']);
        }

        return $data;
    }
}
