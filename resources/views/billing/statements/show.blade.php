@extends('layouts.app')

@section('title', $statement->reference)

@section('content')
    <x-page-header :title="$statement->reference" :subtitle="$statement->customer.' · '.$statement->period"
        :breadcrumbs="['Customers & Billing' => null, 'Statements of account' => route('billing.statements.index'), $statement->reference => null]">
        <button onclick="window.print()" class="btn btn-primary"><i class="bi bi-printer me-1"></i>Print SOA</button>
    </x-page-header>

    {{-- Printable statement --}}
    <div class="card ona-soa">
        <div class="card-body p-4 p-md-5">
            <div class="ona-soa__header d-flex justify-content-between align-items-start pb-3 mb-4">
                <div>
                    <h2 class="h5 fw-bold mb-1">{{ config('okaynauto.store.name') }}</h2>
                    <div class="small text-secondary">{{ config('okaynauto.store.address') }}<br>{{ config('okaynauto.store.contact') }}</div>
                </div>
                <div class="text-end">
                    <div class="h4 fw-bold mb-1">STATEMENT OF ACCOUNT</div>
                    <div class="small">{{ $statement->reference }} · {{ $statement->type }}</div>
                </div>
            </div>

            <div class="row mb-4 small">
                <div class="col-6">
                    <div class="text-secondary">Bill to</div>
                    <div class="fw-semibold">{{ $statement->customer }}</div>
                    <div>{{ $statement->customer_address }}</div>
                </div>
                <div class="col-6 text-end">
                    <div><span class="text-secondary">Period:</span> {{ $statement->period }}</div>
                    <div><span class="text-secondary">Issued:</span> @date($statement->issued_at)</div>
                    <div><span class="text-secondary">Due:</span> <strong>@date($statement->due_date)</strong></div>
                </div>
            </div>

            <table class="table table-sm ona-table">
                <thead><tr><th>Date</th><th>Reference</th><th class="ona-num">Amount (PHP)</th></tr></thead>
                <tbody>
                    @foreach ($statement->lines as $line)
                        <tr><td>@date($line->date, 'M d')</td><td>{{ $line->reference }}</td><td class="ona-num">{{ \App\Support\Format::money($line->amount, false) }}</td></tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr><td colspan="2" class="text-end">Total purchases</td><td class="ona-num">{{ \App\Support\Format::money($statement->total_purchases, false) }}</td></tr>
                    <tr><td colspan="2" class="text-end">Previous balance</td><td class="ona-num">{{ \App\Support\Format::money($statement->previous_balance, false) }}</td></tr>
                    <tr><td colspan="2" class="text-end">Less payments</td><td class="ona-num">({{ \App\Support\Format::money($statement->total_payments, false) }})</td></tr>
                    <tr class="ona-soa__total"><td colspan="2" class="text-end">Outstanding balance</td><td class="ona-num">@money($statement->outstanding)</td></tr>
                </tfoot>
            </table>

            <h3 class="h6 fw-semibold mt-4">Payments received</h3>
            <table class="table table-sm ona-table">
                <thead><tr><th>Date</th><th>OR #</th><th>Method</th><th class="ona-num">Amount</th></tr></thead>
                <tbody>
                    @foreach ($statement->payments as $payment)
                        <tr><td>@date($payment->date)</td><td>{{ $payment->reference }}</td><td>{{ $payment->method }}</td><td class="ona-num">@money($payment->amount)</td></tr>
                    @endforeach
                </tbody>
            </table>

            <p class="small text-secondary mt-4 mb-0">
                Accepted payment methods: Cash, Check, Bank transfer, GCash.
                Payments are applied to the oldest unpaid receipts first.
            </p>
        </div>
    </div>
@endsection
