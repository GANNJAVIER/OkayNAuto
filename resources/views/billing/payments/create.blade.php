@extends('layouts.app')

@section('title', 'Receive payment')

@section('content')
    <x-page-header title="Receive payment" subtitle="Full, partial or advance payment from a credit customer"
        :breadcrumbs="['Customers & Billing' => null, 'Customer payments' => route('billing.payments.index'), 'Receive payment' => null]" />

    <x-card class="mb-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-md-6">
                <label for="customer" class="form-label">Customer<span class="text-danger">*</span></label>
                <select id="customer" name="customer" class="form-select" data-auto-submit>
                    <option value="">Select a customer…</option>
                    @foreach ($customers as $id => $name)
                        <option value="{{ $id }}" @selected($customer?->id === $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-auto">
                <button class="btn btn-outline-secondary">Show balance</button>
            </div>
            @if ($customer)
                <div class="col-md text-md-end">
                    <div class="small text-secondary">Balance</div>
                    <div class="fs-5 fw-semibold">@money($customer->balance)</div>
                    @if ($customer->overdue > 0)<div class="small text-danger">@money($customer->overdue) overdue</div>@endif
                </div>
            @endif
        </form>
    </x-card>

    @if ($customer)
        <form method="POST" action="{{ route('billing.payments.store') }}" data-payment-form>
            @csrf
            <input type="hidden" name="customer_id" value="{{ $customer->id }}">

            <div class="row g-3">
                <div class="col-lg-4">
                    <x-card title="Payment" class="h-100">
                        <x-form.input name="date" type="date" label="Date" :value="today()->toDateString()" :max="today()->toDateString()" required />
                        <x-form.input name="amount" type="number" label="Amount received" required min="0.01" step="0.01"
                            :prepend="config('okaynauto.currency.symbol')" data-payment-amount />
                        <x-form.select name="method" label="Method" required
                            :options="collect(\App\Enums\PaymentMethod::cases())->mapWithKeys(fn ($m) => [$m->value => $m->label()])" />
                        <x-form.input name="reference_no" label="Check no." maxlength="40" help="Required for a check. Not used for cash." data-check-number />
                        <x-form.textarea name="notes" label="Notes" rows="2" />
                    </x-card>
                </div>
                <div class="col-lg-8">
                    <x-card title="Applied to, oldest first" flush class="h-100">
                        @include('billing.payments._receipts', ['receipts' => $openReceipts, 'empty' => 'Nothing unpaid: the whole amount will be an advance', 'preview' => true])
                        <x-slot:footer>
                            <div class="d-flex justify-content-between">
                                <span class="text-secondary">Advance (credit for future purchases)</span>
                                <span class="fw-semibold text-success" data-payment-advance>@money(0)</span>
                            </div>
                        </x-slot:footer>
                    </x-card>
                </div>
            </div>

            <div class="d-flex justify-content-end gap-2 mt-3">
                <a href="{{ route('billing.payments.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary">Save payment</button>
            </div>
        </form>
    @else
        <x-empty-state icon="person" title="Select a customer to see what they owe" />
    @endif
@endsection

@push('scripts')
    @vite('resources/js/pages/billing-payment.js')
@endpush
