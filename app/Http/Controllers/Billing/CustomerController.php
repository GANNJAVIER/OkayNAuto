<?php

namespace App\Http\Controllers\Billing;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Services\Billing\CustomerService;
use App\Services\Billing\PaymentService;
use App\Support\Format;
use App\Support\Input;
use App\Support\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function __construct(private CustomerService $customers) {}

    public function index(Request $request): View
    {
        return view('billing.customers.index', [
            'customers' => Pages::of($this->customers->list($request->only('q', 'status'))),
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
        $id = $this->customers->create($data);

        return redirect()->route('billing.customers.show', $id)
            ->with('success', trim($data['name']).' added as a trusted customer. They can buy on credit now.');
    }

    public function show(int $customer): View
    {
        $found = $this->customers->find($customer);

        // Long histories (a loyal customer has thousands of receipts) are shown a page at a time;
        // each list keeps its own page in the URL.
        return view('billing.customers.show', [
            'customer' => $found,
            'unpaid' => Pages::of($found->open_receipts, pageName: 'unpaid', fragment: 'unpaid-receipts'),
            'payments' => Pages::of($found->payments, pageName: 'payments', fragment: 'payments'),
            'paidReceipts' => Pages::of($found->paid_receipts, pageName: 'paid', fragment: 'paid-receipts'),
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
        $this->customers->update($customer, $data);

        return redirect()->route('billing.customers.show', $customer)
            ->with('success', trim($data['name']).' updated.');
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
        if ($found->credit_exception) {
            return back()->with('error', "{$found->name} may already buy on credit once more.");
        }

        $this->customers->allowCreditException($customer);

        return redirect()->route('billing.customers.show', $customer)
            ->with('success', "{$found->name} may buy on credit once more. The next credit sale uses it up.");
    }

    /**
     * Refund part or all of a customer's advance (money paid beyond what they
     * owed). Leaving it unrefunded keeps it as credit for later purchases.
     * Owner or senior staff (Roles: billing_payment_correct).
     */
    public function refund(Request $request, int $customer, PaymentService $payments): RedirectResponse
    {
        $found = $this->customers->find($customer);

        if ($found->advance <= 0) {
            return back()->with('error', "{$found->name} has no advance to refund.");
        }

        $data = $request->validate([
            'amount' => ['required', ...Input::money(max: (string) $found->advance)],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference_no' => ['required_if:method,check', 'prohibited_if:method,cash', ...Input::reference()],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'amount.max' => 'The refund cannot be more than the advance of '.Format::money($found->advance).'.',
            'reference_no.required_if' => 'Enter the check number: it is required for a check.',
            'reference_no.prohibited_if' => 'A cash refund has no check number. Clear it, or choose Check.',
        ] + Input::messages(phones: [], tins: [], emails: [], names: [], references: ['reference_no']), ['reference_no' => 'check number', 'reason' => 'reason for the refund']);
        PaymentController::ensureOwnerApproved($request);

        $payments->refund($found->id, $data);

        return redirect()->route('billing.customers.show', $customer)
            ->with('success', 'Refund of '.Format::money($data['amount'])." to {$found->name} recorded.");
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?int $except = null): array
    {
        Input::prepare($request, phones: ['phone']);
        $data = $request->validate([
            'name' => Input::businessName(),
            'contact_person' => Input::person(),
            'phone' => Input::phone(required: true),
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'owner_approved' => ['accepted'],
        ], [
            'owner_approved.accepted' => 'Only customers the owner has approved can buy on credit.',
        ] + Input::messages(people: ['contact_person'], emails: [], tins: []));

        $taken = collect($this->customers->options())
            ->except($except)
            ->contains(fn ($name) => mb_strtolower($name) === mb_strtolower(trim($data['name'])));

        if ($taken) {
            throw ValidationException::withMessages(['name' => 'A customer with this name already exists.']);
        }

        return $data;
    }
}
