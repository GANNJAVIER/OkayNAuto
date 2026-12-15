{{--
    Payment history. $payments: collection; $showInvoice: add the invoice column;
    $actions: show the Void button (needs $payable).
--}}
<x-data-table>
    <x-slot:head>
        <th>Payment</th>
        @if ($showInvoice)<th>Invoice</th>@endif
        <th>Method</th>
        <th class="ona-num">Amount</th>
        <th>Status</th>
        @if ($actions)<th class="text-end position-relative"><span class="visually-hidden">Actions</span></th>@endif
    </x-slot:head>
    @forelse ($payments as $payment)
        @php($voided = $payment->status === 'voided')
        <tr @class(['text-secondary' => $voided])>
            <td>
                <span class="fw-semibold">{{ $payment->number }}</span>
                <div class="small text-secondary">@date($payment->paid_on) &middot; {{ $payment->recorded_by }}</div>
                @if ($voided && $payment->note)<div class="small text-danger"><i class="bi bi-info-circle"></i> {{ $payment->note }}</div>@endif
            </td>
            @if ($showInvoice)
                <td><a href="{{ route('suppliers.payables.show', $payment->payable_id) }}">{{ $payment->invoice }}</a></td>
            @endif
            <td>{{ $payment->method->label() }}@if ($payment->reference)<div class="small text-secondary">{{ $payment->reference }}</div>@endif</td>
            <td @class(['ona-num', 'text-decoration-line-through' => $voided])>@money($payment->amount)</td>
            <td><x-status-badge :label="$voided ? 'Voided' : 'Posted'" :variant="$voided ? 'danger' : 'success'" /></td>
            @if ($actions)
                <td class="text-end">
                    @unless ($voided)
                        <button type="button" class="btn btn-sm btn-light text-danger"
                            data-confirm-action="{{ route('suppliers.payables.payments.void', [$payable->id, $payment->number]) }}"
                            data-confirm-title="Void payment {{ $payment->number }}?"
                            data-confirm-message="The {{ \App\Support\Format::money($payment->amount) }} payment stays in the history marked as voided, and the invoice balance goes back up by the same amount."
                            data-confirm-button="Void payment" data-confirm-variant="danger" data-confirm-reason>
                            Void
                        </button>
                    @endunless
                </td>
            @endif
        </tr>
    @empty
        <tr>
            <td colspan="{{ 4 + ($showInvoice ? 1 : 0) + ($actions ? 1 : 0) }}">
                <x-empty-state icon="cash-coin" title="No payments yet">{{ $emptyText ?? 'Payments recorded for this supplier will appear here.' }}</x-empty-state>
            </td>
        </tr>
    @endforelse
</x-data-table>
@if ($payments instanceof \Illuminate\Contracts\Pagination\LengthAwarePaginator)
    <x-pagination :items="$payments" noun="payment" />
@endif
