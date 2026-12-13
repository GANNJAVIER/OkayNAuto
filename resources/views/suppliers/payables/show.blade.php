@extends('layouts.app')

@section('title', $payable->invoice)

@php
    $paid = $payable->balance <= 0;
    $percent = $payable->amount > 0 ? min(100, round($payable->paid / $payable->amount * 100)) : 0;
@endphp

@section('content')
    <x-page-header :title="'Invoice '.$payable->invoice" :subtitle="$payable->supplier"
        :breadcrumbs="['Suppliers' => route('suppliers.index'), 'Accounts payable' => route('suppliers.payables.index'), $payable->invoice => null]">
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#record-payment" @disabled($paid)>
            <i class="bi bi-cash-coin"></i> Record payment
        </button>
    </x-page-header>

    @if ($paid)
        <div class="alert alert-success d-flex align-items-center gap-2">
            <i class="bi bi-check-circle"></i>
            <div>Fully paid. Last payment on @date($payable->payments->where('status', 'posted')->max('paid_on')).</div>
        </div>
    @elseif ($payable->status === \App\Enums\BalanceStatus::Overdue)
        <div class="alert alert-danger d-flex align-items-center gap-2">
            <i class="bi bi-exclamation-octagon"></i>
            <div><strong>{{ abs($payable->days_left) }} {{ \Illuminate\Support\Str::plural('day', abs($payable->days_left)) }} overdue.</strong> @money($payable->balance) was due on @date($payable->due_date).</div>
        </div>
    @elseif ($payable->due_soon)
        <div class="alert alert-warning d-flex align-items-center gap-2">
            <i class="bi bi-alarm"></i>
            <div>Due {{ $payable->days_left === 0 ? 'today' : 'in '.$payable->days_left.' '.\Illuminate\Support\Str::plural('day', $payable->days_left) }} (@date($payable->due_date)).</div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-4">
            <x-card title="Invoice details" class="mb-3">
                <x-slot:actions>
                    <x-status-badge :status="$payable->status" />
                </x-slot:actions>

                <dl class="row small mb-0">
                    <dt class="col-5 text-secondary fw-normal">Supplier</dt>
                    <dd class="col-7"><a href="{{ route('suppliers.show', $payable->supplier_id) }}">{{ $payable->supplier }}</a></dd>
                    <dt class="col-5 text-secondary fw-normal">Payment terms</dt>
                    <dd class="col-7">{{ $payable->payment_term->label() }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Invoice date</dt>
                    <dd class="col-7">@date($payable->invoice_date)</dd>
                    <dt class="col-5 text-secondary fw-normal">Due date</dt>
                    <dd class="col-7">@date($payable->due_date)<div>@include('suppliers._due', ['payable' => $payable])</div></dd>
                    <dt class="col-5 text-secondary fw-normal">Purchase order</dt>
                    <dd class="col-7">@if ($payable->purchase)<a href="{{ route('purchasing.orders.show', $payable->purchase->order_id) }}">{{ $payable->po_ref }}</a>@else{{ $payable->po_ref }}@endif</dd>
                    <dt class="col-5 text-secondary fw-normal">Delivery</dt>
                    <dd class="col-7 mb-0">@if ($payable->purchase)<a href="{{ route('purchasing.deliveries.show', $payable->purchase->delivery_id) }}">{{ $payable->delivery_ref }}</a>@else{{ $payable->delivery_ref }}@endif</dd>
                </dl>
            </x-card>

            <x-card title="Balance">
                <div class="d-flex justify-content-between small mb-1"><span class="text-secondary">Invoice amount</span><span class="ona-tabular">@money($payable->amount)</span></div>
                @if ($payable->credited > 0)
                    <div class="d-flex justify-content-between small mb-1"><span class="text-secondary">Credited for returned items</span><span class="ona-tabular text-success">− @money($payable->credited)</span></div>
                @endif
                <div class="d-flex justify-content-between small mb-2"><span class="text-secondary">Paid</span><span class="ona-tabular text-success">− @money($payable->paid)</span></div>
                <div class="progress mb-2" role="progressbar" aria-label="Amount paid" aria-valuenow="{{ $percent }}" aria-valuemin="0" aria-valuemax="100" style="height: 6px">
                    <div class="progress-bar bg-success" style="width: {{ $percent }}%"></div>
                </div>
                <div class="d-flex justify-content-between border-top pt-2">
                    <span class="fw-semibold">Balance</span>
                    <span class="fw-semibold fs-5 ona-tabular">@money($payable->balance)</span>
                </div>
                <div class="small text-secondary text-end">{{ $percent }}% paid</div>
            </x-card>
        </div>

        <div class="col-lg-8">
            <x-card title="Payment history" flush class="mb-3">
                @include('suppliers.payables._payments-table', [
                    'payments' => $payable->payments, 'showInvoice' => false, 'actions' => true,
                    'emptyText' => 'Record a payment when this invoice is paid, in full or in part.',
                ])
            </x-card>

            @if ($payable->purchase)
                <x-card title="Delivery received">
                    <x-slot:actions>
                        <x-status-badge :label="$payable->purchase->status" :variant="$payable->purchase->variant" />
                    </x-slot:actions>
                    <div class="row text-center g-3">
                        <div class="col-4"><div class="small text-secondary">Items</div><div class="fs-5 fw-semibold">{{ $payable->purchase->items }}</div></div>
                        <div class="col-4"><div class="small text-secondary">Accepted</div><div class="fs-5 fw-semibold text-success">{{ $payable->purchase->accepted }}</div></div>
                        <div class="col-4"><div class="small text-secondary">Rejected</div><div @class(['fs-5 fw-semibold', 'text-danger' => $payable->purchase->rejected])>{{ $payable->purchase->rejected }}</div></div>
                    </div>
                    <p class="small text-secondary mb-0 mt-3">Only accepted items are billed. Rejected items went back with the driver; items found faulty later are sent back as supplier returns in Purchasing.</p>
                </x-card>
            @endif
        </div>
    </div>

    <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
@endsection

@push('modals')
    @unless ($paid)
        @include('suppliers._payment-modal', ['payable' => $payable])
    @endunless
@endpush

@push('scripts')
    @vite('resources/js/pages/suppliers.js')
@endpush
