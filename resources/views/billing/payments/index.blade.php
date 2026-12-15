@extends('layouts.app')

@section('title', 'Customer payments')

@section('content')
    <x-page-header title="Customer payments" subtitle="Money received from credit customers, newest first"
        :breadcrumbs="['Customers & Billing' => null, 'Customer payments' => null]">
        @canopen('billing.payments.create')<a href="{{ route('billing.payments.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Receive payment</a>@endcanopen
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Collected" :value="\App\Support\Format::money($summary['collected'])" icon="cash-coin" variant="success" hint="Matching the filters" />
        </div>
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Payments" :value="$summary['count']" icon="receipt-cutoff" variant="primary" hint="Matching the filters" />
        </div>
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Advances" :value="\App\Support\Format::money($summary['advances'])" icon="wallet2" variant="secondary" hint="Paid beyond what was owed" />
        </div>
    </div>

    <x-card flush>
        <x-slot:actions>
            <x-filter-bar dates placeholder="Search OR no., customer or check no.…">
                <select name="method" class="form-select form-select-sm w-auto" aria-label="Payment method">
                    <option value="">All methods</option>
                    @foreach (\App\Enums\PaymentMethod::cases() as $method)
                        <option value="{{ $method->value }}" @selected(request('method') === $method->value)>{{ $method->label() }}</option>
                    @endforeach
                </select>
            </x-filter-bar>
        </x-slot:actions>

        <x-data-table>
            <x-slot:head>
                <th>OR no.</th>
                <th>Date</th>
                <th>Customer</th>
                <th>Method</th>
                <th class="ona-num">Amount</th>
                <th>Applied to</th>
                <th class="ona-num">Advance</th>
                <th>Received by</th>
            </x-slot:head>
            @forelse ($payments as $payment)
                <tr>
                    <td>
                        <a href="{{ route('billing.payments.show', $payment->id) }}">{{ $payment->reference }}</a>
                        @if ($payment->status === 'voided')<span class="badge text-bg-secondary ms-1">Voided</span>@endif
                    </td>
                    <td>@date($payment->date)</td>
                    <td><a href="{{ route('billing.customers.show', $payment->customer_id) }}">{{ $payment->customer }}</a></td>
                    <td>
                        {{ $payment->method->label() }}
                        @if ($payment->reference_no)<div class="small text-secondary">{{ $payment->reference_no }}</div>@endif
                    </td>
                    <td class="ona-num fw-semibold">@money($payment->amount)</td>
                    <td class="small">
                        @if ($payment->allocations->count() > 4)
                            {{ $payment->allocations->take(3)->pluck('reference')->join(', ') }}
                            <a href="{{ route('billing.payments.show', $payment->id) }}" class="text-nowrap">and {{ number_format($payment->allocations->count() - 3) }} more</a>
                        @else
                            {{ $payment->allocations->pluck('reference')->join(', ') ?: '—' }}
                        @endif
                    </td>
                    <td class="ona-num {{ $payment->advance > 0 ? 'text-success' : 'text-secondary' }}">@money($payment->advance)</td>
                    <td class="small">{{ $payment->received_by }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="8">
                        <x-empty-state icon="search" title="No payments match your filters">
                            <a href="{{ route('billing.payments.index') }}">Clear filters</a>
                        </x-empty-state>
                    </td>
                </tr>
            @endforelse
        </x-data-table>
        <x-pagination :items="$payments" noun="payment" />
    </x-card>
@endsection
