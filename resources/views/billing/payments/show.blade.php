@extends('layouts.app')

@section('title', $payment->reference)

@section('content')
    <x-page-header :title="'Payment '.$payment->reference" :subtitle="\App\Support\Format::date($payment->date).' · '.$payment->customer"
        :breadcrumbs="['Customers & Billing' => null, 'Customer payments' => route('billing.payments.index'), $payment->reference => null]">
        <a href="{{ route('billing.customers.show', $payment->customer_id) }}" class="btn btn-outline-secondary">View customer</a>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Amount received" :value="\App\Support\Format::money($payment->amount)" icon="cash-coin" variant="success"
                :hint="$payment->method->label().($payment->reference_no ? ' · '.$payment->reference_no : '')" />
        </div>
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Applied to receipts" :value="\App\Support\Format::money($payment->applied)" icon="receipt" variant="primary"
                :hint="$payment->allocations->count().' '.Str::plural('receipt', $payment->allocations->count()).', oldest first'" />
        </div>
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Advance" :value="\App\Support\Format::money($payment->advance)" icon="wallet2" variant="secondary" hint="Kept as credit for future purchases" />
        </div>
    </div>

    <x-card title="Applied to" flush>
        <x-data-table>
            <x-slot:head><th>Receipt</th><th>Receipt date</th><th class="ona-num">Applied</th></x-slot:head>
            @forelse ($payment->allocations as $allocation)
                <tr>
                    <td>{{ $allocation->reference }}</td>
                    <td>@date($allocation->date)</td>
                    <td class="ona-num">@money($allocation->amount)</td>
                </tr>
            @empty
                <tr><td colspan="3"><x-empty-state title="Nothing was owed: the whole amount is an advance" /></td></tr>
            @endforelse
        </x-data-table>
        <x-slot:footer>
            <span class="small text-secondary">Received by {{ $payment->received_by }}@if ($payment->notes) · {{ $payment->notes }}@endif</span>
        </x-slot:footer>
    </x-card>
@endsection
