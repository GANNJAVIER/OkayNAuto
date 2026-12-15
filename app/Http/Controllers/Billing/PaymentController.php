<?php

namespace App\Http\Controllers\Billing;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Services\Billing\CustomerService;
use App\Services\Billing\PaymentService;
use App\Support\Format;
use App\Support\Pages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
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
            'date' => ['required', 'date', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:10000000'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference_no' => ['nullable', 'required_if:method,check', 'prohibited_if:method,cash', 'string', 'max:40', 'regex:'.\App\Support\Input::REFERENCE],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'customer_id.required' => 'Choose the customer who paid.',
            'date.before_or_equal' => 'The payment date cannot be in the future.',
            'reference_no.required_if' => 'Enter the check number: it is required for a check.',
            'reference_no.prohibited_if' => 'A cash payment has no check number. Clear it, or choose Check.',
        ], ['reference_no' => 'check number']);

        $payment = $this->payments->record($data);

        return redirect()->route('billing.payments.show', $payment->id)
            ->with('success', "{$payment->reference}: payment of ".Format::money($payment->amount)." from {$payment->customer} recorded."
                .($payment->allocations->isNotEmpty() ? ' Applied to '.Format::list($payment->allocations->pluck('reference')).'.' : '')
                .($payment->advance > 0 ? ' '.Format::money($payment->advance).' kept as an advance.' : ''));
    }

    public function show(int $payment): View
    {
        return view('billing.payments.show', [
            'payment' => $this->payments->find($payment),
        ]);
    }

    /**
     * Correct a payment entered wrongly (amount, method or reference). What it
     * said before stays in its history; the corrected payment is applied again,
     * oldest receipts first. Owner or senior staff (Roles: billing_payment_correct).
     */
    public function update(Request $request, int $payment): RedirectResponse
    {
        $record = $this->payments->find($payment);

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:10000000'],
            'method' => ['required', Rule::enum(PaymentMethod::class)],
            'reference_no' => ['nullable', 'required_if:method,check', 'prohibited_if:method,cash', 'string', 'max:40', 'regex:'.\App\Support\Input::REFERENCE],
            'reason' => ['required', 'string', 'max:255'],
        ], [
            'reference_no.required_if' => 'Enter the check number: it is required for a check.',
            'reference_no.prohibited_if' => 'A cash payment has no check number. Clear it, or choose Check.',
            'reason.required' => 'Say why the payment is being corrected. It is kept in the audit trail.',
        ], ['reference_no' => 'check number', 'reason' => 'reason for the correction']);
        self::ensureOwnerApproved($request);

        $this->payments->correct($record->id, $data);

        return redirect()->route('billing.payments.show', $record->id)
            ->with('success', "Payment {$record->reference} corrected to ".Format::money($data['amount']).'.');
    }

    /**
     * Void a payment recorded by mistake: it stays in the history marked as
     * voided, and the receipts it paid are unpaid again.
     */
    public function void(Request $request, int $payment): RedirectResponse
    {
        $record = $this->payments->find($payment);

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => 'reason for voiding']);
        self::ensureOwnerApproved($request);

        $this->payments->void($record->id, $data['reason']);

        return redirect()->route('billing.payments.show', $record->id)
            ->with('success', "Payment {$record->reference} voided.");
    }

    /**
     * Roles at "Owner approval" for payment corrections (Roles & Permissions)
     * confirm the owner approved it at the counter (a tick box on the form).
     */
    public static function ensureOwnerApproved(Request $request): void
    {
        if ($request->user()->needsApproval('billing_payment_correct') && ! $request->boolean('owner_approved')) {
            throw ValidationException::withMessages(['owner_approved' => "This needs the owner's approval. Ask the owner, then tick the box."]);
        }
    }
}
