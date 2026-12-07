@extends('layouts.app')

@section('title', 'Sales history')

@section('content')
    <x-page-header title="Sales history" subtitle="Cash and credit sales. Completed transactions are never deleted."
        :breadcrumbs="['Sales' => null, 'Sales history' => null]">
        <a href="{{ route('sales.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>New sale</a>
    </x-page-header>

    <x-card flush>
        <x-slot:actions>
            <x-filter-bar dates placeholder="Receipt or customer">
                <select name="payment_type" class="form-select form-select-sm w-auto" aria-label="Payment type">
                    <option value="">Cash &amp; credit</option>
                    @foreach (\App\Enums\PaymentType::cases() as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </select>
            </x-filter-bar>
        </x-slot:actions>

        <x-data-table>
            <x-slot:head><th>Receipt</th><th>Date</th><th>Customer</th><th>Payment</th><th>Cashier</th><th class="ona-num">Total</th><th>Status</th></x-slot:head>
            @foreach ($sales as $sale)
                <tr>
                    <td><a href="{{ route('sales.show', $sale->id) }}" class="fw-semibold">{{ $sale->reference }}</a></td>
                    <td class="text-nowrap">@date($sale->date, 'M d, Y g:i A')</td>
                    <td>{{ $sale->customer }}</td>
                    <td><x-status-badge :status="$sale->payment_type" /></td>
                    <td>{{ $sale->cashier }}</td>
                    <td class="ona-num">@money($sale->total)</td>
                    <td><x-status-badge :status="$sale->status" /></td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection
