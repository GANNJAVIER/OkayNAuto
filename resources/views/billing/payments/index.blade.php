@extends('layouts.app')

@section('title', 'Customer payments')

@section('content')
    <x-page-header title="Customer payments" subtitle="Partial, full and advance payments. Applied to the oldest unpaid receipts first."
        :breadcrumbs="['Customers & Billing' => null, 'Customer payments' => null]">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#receive-payment"><i class="bi bi-cash-coin me-1"></i>Receive payment</button>
    </x-page-header>

    <x-card flush>
        <x-slot:actions><x-filter-bar dates placeholder="OR number or customer" /></x-slot:actions>
        <x-data-table>
            <x-slot:head><th>OR #</th><th>Date</th><th>Customer</th><th>Method</th><th>Applied to</th><th>Received by</th><th class="ona-num">Amount</th></x-slot:head>
            @foreach ($payments as $payment)
                <tr>
                    <td class="fw-semibold">{{ $payment->reference }}</td>
                    <td>@date($payment->date)</td>
                    <td>{{ $payment->customer }}</td>
                    <td>{{ $payment->method }}</td>
                    <td class="small text-secondary">{{ $payment->applied_to }}</td>
                    <td>{{ $payment->received_by }}</td>
                    <td class="ona-num">@money($payment->amount)</td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection

@push('modals')
    <form method="POST" action="{{ route('billing.payments.store') }}">
        @csrf
        <x-modal id="receive-payment" title="Receive customer payment">
            <x-form.select name="customer_id" label="Customer" placeholder="Select customer" required :options="$customers->pluck('name', 'id')->all()" :selected="request('customer')" />
            <x-form.input name="amount" label="Amount" type="number" step="0.01" min="0" prepend="₱" required help="Excess payments are credited to the account or refunded." />
            <x-form.input name="paid_at" label="Payment date" type="date" :value="now()->toDateString()" required />
            <x-form.select name="method" label="Method" :options="array_combine($methods, $methods)" />
            <x-form.input name="reference" label="Reference no." />
            <x-slot:footer>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Record payment</button>
            </x-slot:footer>
        </x-modal>
    </form>
@endpush

@if (request('customer'))
    @push('scripts')
        <script type="module">
            bootstrap.Modal.getOrCreateInstance('#receive-payment').show();
        </script>
    @endpush
@endif
