<?php

namespace App\Http\Controllers\Suppliers;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Services\Suppliers\SupplierService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Payments made to suppliers against an invoice. Payments are never deleted;
 * a wrong entry is voided with a reason and stays in the history.
 */
class PayablePaymentController extends Controller
{
    public function __construct(private SupplierService $suppliers) {}

    public function store(Request $request, int $payable): RedirectResponse
    {
        $invoice = $this->suppliers->findPayable($payable) ?? abort(404);

        if ($invoice->balance <= 0) {
            return back()->with('error', "{$invoice->invoice} is already fully paid.");
        }

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:'.$invoice->balance],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'method' => ['required', Rule::enum(PaymentMethod::class)->only(PaymentMethod::forSuppliers())],
            'reference' => ['required', 'string', 'max:40', 'regex:'.\App\Support\Input::REFERENCE],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'amount.max' => 'The amount cannot be more than the balance of '.Format::money($invoice->balance).'.',
            'reference.required' => 'Enter the check number.',
            'method.enum' => 'Suppliers are paid by check only.',
        ], ['paid_on' => 'payment date', 'method' => 'payment method']);

        $number = $this->suppliers->recordPayment($payable, $data);

        return redirect()->route('suppliers.payables.show', [$payable])
            ->with('success', "{$number}: payment of ".Format::money($data['amount'])." recorded for {$invoice->invoice}.");
    }

    /**
     * {number} is the payment number (PAY-0031), not a numeric id, so it is
     * not the globally constrained {payment} parameter.
     */
    public function void(Request $request, int $payable, string $number): RedirectResponse
    {
        $invoice = $this->suppliers->findPayable($payable) ?? abort(404);
        $record = $invoice->payments->firstWhere('number', $number) ?? abort(404);

        if ($record->status !== 'posted') {
            return back()->with('error', "Payment {$number} is already voided.");
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => 'reason for voiding']);
        $this->suppliers->voidPayment($payable, $number, $data['reason']);

        return redirect()->route('suppliers.payables.show', [$payable])
            ->with('success', "Payment {$number} voided.");
    }
}
