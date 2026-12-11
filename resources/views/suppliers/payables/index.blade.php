@extends('layouts.app')

@section('title', 'Accounts payable')

@php
    $quickFilters = [
        '' => 'All',
        'open' => 'Open',
        'due_soon' => 'Due in 7 days',
        'overdue' => 'Overdue',
        'partial' => 'Partially paid',
        'paid' => 'Paid',
    ];
@endphp

@section('content')
    <x-page-header title="Accounts payable" subtitle="Supplier invoices from accepted deliveries, their due dates and payments."
        :breadcrumbs="['Suppliers' => route('suppliers.index'), 'Accounts payable' => null]">
        @include('partials.preview-states')
        {{-- Print opens every row (?print=1), not just this page --}}
        <a href="{{ \App\Support\Pages::printUrl() }}" class="btn btn-outline-secondary" title="Print every row, or choose Save as PDF in the print dialog"><i class="bi bi-printer"></i> Print / PDF</a>
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Outstanding" :value="\App\Support\Format::money($summary['outstanding'])" icon="wallet2" variant="warning"
                :hint="$summary['open_count'].' open '.\Illuminate\Support\Str::plural('invoice', $summary['open_count'])" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Overdue" :value="\App\Support\Format::money($summary['overdue'])" icon="exclamation-octagon" variant="danger"
                :hint="$summary['overdue_count'].' past the due date'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Due in 7 days" :value="\App\Support\Format::money($summary['due_soon'])" icon="alarm" variant="info"
                :hint="$summary['due_soon_count'].' '.\Illuminate\Support\Str::plural('invoice', $summary['due_soon_count'])" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Paid this month" :value="\App\Support\Format::money($summary['paid_this_month'])" icon="check2-circle" variant="success" hint="Posted payments" />
        </div>
    </div>

    @if ($loadError)
        @include('partials.load-error', ['what' => 'supplier invoices'])
    @else
        <ul class="nav nav-pills mb-3 d-print-none">
            @foreach ($quickFilters as $value => $label)
                <li class="nav-item">
                    <a @class(['nav-link py-1 px-3', 'active' => request('status') == $value])
                        href="{{ route('suppliers.payables.index', array_filter(['status' => $value, 'supplier' => request('supplier')])) }}">{{ $label }}</a>
                </li>
            @endforeach
        </ul>

        <x-card flush>
            <div class="px-3 py-2 border-bottom d-print-none">
                <x-filter-bar dates placeholder="Invoice, supplier, DR or PO no.…">
                    <input type="hidden" name="status" value="{{ request('status') }}">
                    <select name="supplier" class="form-select form-select-sm w-auto" aria-label="Supplier">
                        <option value="">All suppliers</option>
                        @foreach ($supplierOptions as $id => $name)
                            <option value="{{ $id }}" @selected((string) request('supplier') === (string) $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                    @if ($filtered)
                        <a href="{{ route('suppliers.payables.index') }}" class="btn btn-sm btn-link">Clear</a>
                    @endif
                </x-filter-bar>
            </div>

            <x-data-table>
                <x-slot:head>
                    <th>Invoice</th>
                    <th>Supplier</th>
                    <th>Due date</th>
                    <th class="ona-num">Amount</th>
                    <th class="ona-num">Paid</th>
                    <th class="ona-num">Balance</th>
                    <th>Status</th>
                    <th class="text-end d-print-none position-relative"><span class="visually-hidden">Actions</span></th>
                </x-slot:head>

                @forelse ($payables as $payable)
                    <tr>
                        <td class="text-nowrap">
                            <a href="{{ route('suppliers.payables.show', $payable->id) }}" class="fw-semibold">{{ $payable->invoice }}</a>
                            <div class="small text-secondary">@date($payable->invoice_date) &middot; {{ $payable->delivery_ref }}</div>
                        </td>
                        <td>
                            <a href="{{ route('suppliers.show', $payable->supplier_id) }}" class="text-body">{{ $payable->supplier }}</a>
                            <div class="small text-secondary">{{ $payable->payment_term->label() }}</div>
                        </td>
                        <td class="text-nowrap">@date($payable->due_date)<div>@include('suppliers._due', ['payable' => $payable])</div></td>
                        <td class="ona-num">@money($payable->amount)</td>
                        <td class="ona-num text-secondary">@money($payable->paid)</td>
                        <td class="ona-num fw-semibold">@money($payable->balance)</td>
                        <td><x-status-badge :status="$payable->status" /></td>
                        <td class="text-end text-nowrap d-print-none">
                            @if ($payable->balance > 0)
                                <button type="button" class="btn btn-sm btn-outline-primary" data-payable-id="{{ $payable->id }}"
                                    data-payment="{{ json_encode([
                                        'id' => $payable->id,
                                        'action' => route('suppliers.payables.payments.store', $payable->id),
                                        'invoice' => $payable->invoice,
                                        'supplier' => $payable->supplier,
                                        'due' => \App\Support\Format::date($payable->due_date),
                                        'balance' => $payable->balance,
                                    ]) }}">
                                    Pay
                                </button>
                            @endif
                            <a href="{{ route('suppliers.payables.show', $payable->id) }}" class="btn btn-sm btn-light" aria-label="View {{ $payable->invoice }}"><i class="bi bi-chevron-right"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            @if ($filtered)
                                <x-empty-state icon="search" title="No invoices match your filters">
                                    <a href="{{ route('suppliers.payables.index') }}">Clear the filters</a> to see every invoice.
                                </x-empty-state>
                            @else
                                <x-empty-state icon="check2-all" title="No supplier invoices">
                                    Invoices are created when Purchasing accepts a delivery. Nothing is owed to suppliers right now.
                                </x-empty-state>
                            @endif
                        </td>
                    </tr>
                @endforelse

                @if ($allPayables->isNotEmpty())
                    <x-slot:foot>
                        <tr class="fw-semibold">
                            <td colspan="3">Total ({{ $allPayables->count() }} {{ \Illuminate\Support\Str::plural('invoice', $allPayables->count()) }}{{ $payables->hasPages() ? ', all pages' : '' }})</td>
                            <td class="ona-num">@money($allPayables->sum('amount'))</td>
                            <td class="ona-num">@money($allPayables->sum('paid'))</td>
                            <td class="ona-num">@money($allPayables->sum('balance'))</td>
                            <td colspan="2"></td>
                        </tr>
                    </x-slot:foot>
                @endif
            </x-data-table>
            <x-pagination :items="$payables" noun="invoice" />
        </x-card>
    @endif

    <div hidden data-reopen-modal="{{ old('_modal') }}" data-reopen-payable="{{ old('payable_id') }}"></div>
@endsection

@push('modals')
    @include('suppliers._payment-modal')
@endpush

@push('scripts')
    @vite('resources/js/pages/suppliers.js')
@endpush
