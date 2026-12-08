@extends('layouts.app')

@section('title', $statement->number)

@section('content')
    @php($customer = $statement->customer)

    <div class="d-print-none">
        <x-page-header :title="'Statement of account: '.$customer->name" :subtitle="$statement->covers.' · '.$statement->label"
            :breadcrumbs="['Customers & Billing' => null, 'Statements of account' => route('billing.statements.index', ['type' => $period['type'], 'month' => $period['month'], 'date' => $period['date']]), $customer->name => null]">
            <a href="{{ route('billing.customers.show', $customer->id) }}" class="btn btn-outline-secondary">View customer</a>
            <button type="button" class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
        </x-page-header>

        <div class="mb-3">@include('billing.statements._period', ['months' => $months])</div>
    </div>

    <x-card>
        {{-- Letterhead --}}
        <div class="d-flex flex-wrap justify-content-between gap-3 pb-3 mb-3 border-bottom">
            <div>
                <div class="fs-5 fw-bold">{{ config('okaynauto.store.name') }}</div>
                <div class="small text-secondary">{{ config('okaynauto.store.address') }}</div>
                <div class="small text-secondary">{{ config('okaynauto.store.contact') }}</div>
                @if (config('okaynauto.store.tin'))<div class="small text-secondary">TIN {{ config('okaynauto.store.tin') }}</div>@endif
            </div>
            <div class="text-sm-end">
                <div class="fs-5 fw-bold text-uppercase">Statement of account</div>
                <div class="fw-semibold">{{ $statement->covers }}</div>
                <div class="small">{{ $statement->type === 'final' ? 'Final (month-end)' : 'As of date' }}</div>
                <div class="small text-secondary">No. {{ $statement->number }}</div>
                <div class="small text-secondary">Period @date($statement->start) to @date($statement->end)</div>
            </div>
        </div>

        {{-- Customer and summary --}}
        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="small text-secondary text-uppercase">Bill to</div>
                <div class="fw-semibold">{{ $customer->name }}</div>
                <div class="small">{{ $customer->contact_person }} · {{ $customer->phone }}</div>
                <div class="small">{{ $customer->address }}</div>
                <div class="small text-secondary mt-1">Terms: {{ $customer->terms }}</div>
            </div>
            <div class="col-md-6">
                <table class="table table-sm mb-0">
                    <tr><td>Previous balance</td><td class="ona-num">@money($statement->previous_balance)</td></tr>
                    <tr><td>Add: charges</td><td class="ona-num">@money($statement->charges)</td></tr>
                    <tr><td>Less: payments</td><td class="ona-num">(@money($statement->payments))</td></tr>
                    <tr class="fw-bold fs-6">
                        @if ($statement->ending_balance < 0)
                            <td>Advance (in your favor)</td><td class="ona-num text-success">@money(-$statement->ending_balance)</td>
                        @else
                            <td>Outstanding balance</td><td class="ona-num">@money($statement->ending_balance)</td>
                        @endif
                    </tr>
                    @if ($statement->type === 'final' && $statement->ending_balance > 0)
                        <tr class="fw-semibold"><td>Please pay by</td><td class="ona-num">@date($statement->due_date)</td></tr>
                    @endif
                </table>
            </div>
        </div>

        {{-- Activity --}}
        <h2 class="h6 text-uppercase text-secondary">Activity</h2>
        <x-data-table class="table-sm">
            <x-slot:head>
                <th>Date</th>
                <th>Reference</th>
                <th>Description</th>
                <th class="ona-num">Charges</th>
                <th class="ona-num">Payments</th>
                <th class="ona-num">Balance</th>
            </x-slot:head>
            <tr class="text-secondary">
                <td>@date($statement->start)</td>
                <td></td>
                <td>Balance brought forward</td>
                <td></td>
                <td></td>
                <td class="ona-num">@money($statement->previous_balance)</td>
            </tr>
            @forelse ($statement->lines as $line)
                <tr>
                    <td>@date($line->date)</td>
                    <td>{{ $line->reference }}</td>
                    <td>{{ $line->description }}</td>
                    <td class="ona-num">{{ $line->charge ? \App\Support\Format::money($line->charge) : '' }}</td>
                    <td class="ona-num">{{ $line->payment ? \App\Support\Format::money($line->payment) : '' }}</td>
                    <td class="ona-num">@money($line->balance)</td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-secondary">No charges or payments in this period.</td></tr>
            @endforelse
        </x-data-table>

        {{-- Unpaid receipts and aging --}}
        <div class="row g-4 mt-1">
            <div class="col-lg-8">
                <h2 class="h6 text-uppercase text-secondary">Unpaid receipts as of @date($statement->end)</h2>
                <x-data-table class="table-sm">
                    <x-slot:head><th>Receipt</th><th>Date</th><th>Due</th><th class="ona-num">Balance</th></x-slot:head>
                    @forelse ($statement->open_receipts as $receipt)
                        <tr>
                            <td>{{ $receipt->reference }}</td>
                            <td>@date($receipt->date)</td>
                            <td>
                                @date($receipt->due_date)
                                @if ($receipt->days_overdue > 0)<span class="small text-danger">({{ $receipt->days_overdue }} days overdue)</span>@endif
                            </td>
                            <td class="ona-num">@money($receipt->balance)</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-secondary">None. Thank you!</td></tr>
                    @endforelse
                </x-data-table>
            </div>
            <div class="col-lg-4">
                <h2 class="h6 text-uppercase text-secondary">Aging</h2>
                <table class="table table-sm mb-0">
                    @foreach ($statement->aging['labels'] as $i => $label)
                        <tr><td>{{ $label }}</td><td class="ona-num">@money($statement->aging['values'][$i])</td></tr>
                    @endforeach
                </table>
            </div>
        </div>

        <p class="small text-secondary mt-4 mb-0">
            @if ($statement->type === 'final')
                Please settle the outstanding balance by @date($statement->due_date).
            @else
                This is a balance check, not a bill. Charges from @date($statement->start) on will be billed on the month-end statement.
            @endif
            Accounts still owing after the due date are put on credit hold.
            Questions about this statement: {{ config('okaynauto.store.contact') }}.
        </p>
    </x-card>
@endsection
