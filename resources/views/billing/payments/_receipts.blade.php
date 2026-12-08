{{--
    Unpaid receipts table, in the order given (the customer profile passes
    newest first). Needs: $receipts, $empty (message).
    With $preview = true, adds an "Applies" column filled in by
    resources/js/pages/billing-payment.js as the payment amount is typed;
    the payment screen must pass oldest first, the order payments are applied.
--}}
@php($preview ??= false)

<x-data-table>
    <x-slot:head>
        <th>Receipt</th>
        <th>Date</th>
        <th>Due</th>
        <th class="ona-num">Amount</th>
        <th class="ona-num">Paid</th>
        <th class="ona-num">Balance</th>
        <th>Status</th>
        @if ($preview)<th class="ona-num">Applies</th><th class="ona-num">Left to pay</th>@endif
    </x-slot:head>
    @forelse ($receipts as $receipt)
        <tr @if ($preview) data-receipt data-balance="{{ $receipt->balance }}" @endif>
            <td>
                {{ $receipt->reference }}
                <div class="small text-secondary">{{ $receipt->description }}</div>
            </td>
            <td>@date($receipt->date)</td>
            <td>
                @date($receipt->due_date)
                @if ($receipt->days_overdue > 0)
                    <div class="small text-danger">{{ $receipt->days_overdue }} days overdue</div>
                @endif
            </td>
            <td class="ona-num">@money($receipt->amount)</td>
            <td class="ona-num">@money($receipt->paid)</td>
            <td class="ona-num fw-semibold">@money($receipt->balance)</td>
            <td><x-status-badge :status="$receipt->status" /></td>
            @if ($preview)
                <td class="ona-num text-success" data-applies>—</td>
                <td class="ona-num" data-left>@money($receipt->balance)</td>
            @endif
        </tr>
    @empty
        <tr><td colspan="{{ $preview ? 9 : 7 }}"><x-empty-state icon="check-circle" :title="$empty" /></td></tr>
    @endforelse
</x-data-table>
