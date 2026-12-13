<?php

namespace App\Http\Controllers\Sales;

use App\Enums\PaymentType;
use App\Enums\SaleStatus;
use App\Http\Controllers\Controller;
use App\Services\Sales\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Cancelling a sale. Sales are never deleted: the cashier requests a
 * cancellation with a reason, and the owner approves or rejects it
 * (Roles & Permissions: "Cancel a completed sale" = owner approval).
 */
class SaleCancellationController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function store(Request $request, int $sale): RedirectResponse
    {
        $record = $this->sales->find($sale) ?? abort(404, 'Sale not found.');

        if (! in_array($record->status, [SaleStatus::Completed, SaleStatus::PartiallyReleased], true)) {
            return back()->with('error', "{$record->number} is already {$record->status->label()}.");
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => 'reason for cancelling']);
        $this->sales->requestCancellation($record->id, $data['reason']);

        return redirect()->route('sales.show', $record->id)
            ->with('success', "Cancellation of {$record->number} requested. It waits for the owner's approval.");
    }

    /** Owner only. */
    public function approve(int $sale): RedirectResponse
    {
        $record = $this->requested($sale);
        if ($record instanceof RedirectResponse) {
            return $record;
        }

        $effect = $record->payment_type === PaymentType::Credit
            ? " Its charge is removed from {$record->customer}'s account."
            : ' Refund the cash to the customer.';

        $this->sales->approveCancellation($record->id);

        return redirect()->route('sales.show', $record->id)
            ->with('success', "{$record->number} cancelled. Released items go back to stock.{$effect}");
    }

    /** Owner only. */
    public function reject(Request $request, int $sale): RedirectResponse
    {
        $record = $this->requested($sale);
        if ($record instanceof RedirectResponse) {
            return $record;
        }

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']], [], ['reason' => 'reason for rejecting']);
        $this->sales->rejectCancellation($record->id, $data['reason']);

        return redirect()->route('sales.show', $record->id)
            ->with('success', "Cancellation of {$record->number} rejected. The sale stands.");
    }

    private function requested(int $sale): object
    {
        $record = $this->sales->find($sale) ?? abort(404, 'Sale not found.');

        return $record->status === SaleStatus::CancelRequested
            ? $record
            : back()->with('error', "{$record->number} has no cancellation waiting for approval.");
    }
}
