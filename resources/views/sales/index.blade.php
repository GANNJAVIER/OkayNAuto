@extends('layouts.app')

@section('title', 'Sales history')

@use('App\Enums\SaleStatus')
@use('App\Support\Format')
@use('Illuminate\Support\Str')

@php
    $quickFilters = [
        'All' => [],
        'Cash' => ['type' => 'cash'],
        'Credit' => ['type' => 'credit'],
        'Pending items' => ['status' => SaleStatus::PartiallyReleased->value],
        'Cancellation requested' => ['status' => SaleStatus::CancelRequested->value],
        'Cancelled' => ['status' => SaleStatus::Cancelled->value],
    ];
    $isActive = fn (array $query) => request('type') == ($query['type'] ?? null) && request('status') == ($query['status'] ?? null);
@endphp

@section('content')
    <x-page-header title="Sales history" subtitle="Every receipt, newest first. Sales are never deleted; cancellations need the owner's approval."
        :breadcrumbs="['Sales' => null, 'Sales history' => null]">
        @include('partials.preview-states')
        @canopen('sales.returns.create')
        <a href="{{ route('sales.returns.create') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-return-left"></i> Return / exchange</a>
        @endcanopen
        <a href="{{ route('sales.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> New sale</a>
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            {{-- Receipt totals (after discounts, before refunds). Net sales are on the dashboard and the Sales & Profit report. --}}
            <x-stat-card label="Receipts today" :value="Format::money($summary['sales_today'])" icon="cash-stack" variant="success"
                :hint="$summary['transactions_today'].' '.Str::plural('sale', $summary['transactions_today']).' · before refunds'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Cash / credit today" :value="Format::money($summary['cash_today'])" icon="wallet2" variant="primary"
                :hint="Format::money($summary['credit_today']).' on credit'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Pending items" :value="$summary['pending_items']" icon="hourglass-split" variant="warning"
                :hint="'On '.$summary['pending_sales'].' '.Str::plural('sale', $summary['pending_sales']).', waiting for stock'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Cancellations to approve" :value="$summary['cancel_requests']" icon="x-circle" variant="info" hint="Owner approves or rejects" />
        </div>
    </div>

    @if ($loadError)
        @include('partials.load-error', ['what' => 'sales'])
    @else
        <ul class="nav nav-pills mb-3 d-print-none">
            @foreach ($quickFilters as $label => $query)
                <li class="nav-item">
                    <a @class(['nav-link py-1 px-3', 'active' => $isActive($query)]) href="{{ route('sales.index', $query) }}">{{ $label }}</a>
                </li>
            @endforeach
        </ul>

        <x-card flush>
            <div class="px-3 py-2 border-bottom d-print-none">
                <x-filter-bar dates placeholder="Receipt no., customer or product…">
                    <input type="hidden" name="type" value="{{ request('type') }}">
                    <input type="hidden" name="status" value="{{ request('status') }}">
                    @if ($filtered)
                        <a href="{{ route('sales.index') }}" class="btn btn-sm btn-link">Clear</a>
                    @endif
                </x-filter-bar>
            </div>

            <x-data-table>
                <x-slot:head>
                    <th>Receipt</th>
                    <th>Customer</th>
                    <th>Payment</th>
                    <th class="ona-num">Items</th>
                    <th class="ona-num">Total</th>
                    <th>Status</th>
                    <th>Cashier</th>
                    <th class="text-end"><span class="visually-hidden">Actions</span></th>
                </x-slot:head>

                @forelse ($sales as $sale)
                    <tr @class(['text-secondary' => $sale->status === SaleStatus::Cancelled])>
                        <td class="text-nowrap">
                            <a href="{{ route('sales.show', $sale->id) }}" class="fw-semibold">{{ $sale->number }}</a>
                            <div class="small text-secondary">@date($sale->date, 'M d, Y g:i A')</div>
                        </td>
                        <td>
                            @if ($sale->customer_id && \App\Support\Access::route('billing.customers.show'))
                                <a href="{{ route('billing.customers.show', $sale->customer_id) }}" class="text-body">{{ $sale->customer }}</a>
                            @else
                                {{ $sale->customer }}
                            @endif
                        </td>
                        <td><x-status-badge :status="$sale->payment_type" /></td>
                        <td class="ona-num">
                            {{ $sale->item_count }}
                            @if ($sale->pending_qty)<div class="small text-warning-emphasis">{{ $sale->pending_qty }} pending</div>@endif
                        </td>
                        <td @class(['ona-num fw-semibold', 'text-decoration-line-through' => $sale->status === SaleStatus::Cancelled])>
                            @money($sale->total)
                            @if ($sale->discount > 0)<div class="small text-secondary fw-normal">less @money($sale->discount)</div>@endif
                        </td>
                        <td><x-status-badge :status="$sale->status" /></td>
                        <td class="small">{{ $sale->cashier }}</td>
                        <td class="text-end">
                            <a href="{{ route('sales.show', $sale->id) }}" class="btn btn-sm btn-light" aria-label="View {{ $sale->number }}"><i class="bi bi-chevron-right"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            @if ($filtered)
                                <x-empty-state icon="search" title="No sales match your filters">
                                    <a href="{{ route('sales.index') }}">Clear the filters</a> to see every sale.
                                </x-empty-state>
                            @else
                                <x-empty-state icon="receipt" title="No sales yet">
                                    <a href="{{ route('sales.create') }}">Record the first sale</a>. It will appear here with its receipt.
                                </x-empty-state>
                            @endif
                        </td>
                    </tr>
                @endforelse

                @if ($allSales->isNotEmpty())
                    @php($counted = $allSales->where('status', '!=', SaleStatus::Cancelled))
                    <x-slot:foot>
                        <tr class="fw-semibold">
                            <td colspan="3">Total ({{ $counted->count() }} {{ Str::plural('sale', $counted->count()) }}, cancelled not counted{{ $sales->hasPages() ? ', all pages' : '' }})</td>
                            <td class="ona-num">{{ $counted->sum('item_count') }}</td>
                            <td class="ona-num">@money($counted->sum('total'))</td>
                            <td colspan="3"></td>
                        </tr>
                    </x-slot:foot>
                @endif
            </x-data-table>
            <x-pagination :items="$sales" noun="sale" />
        </x-card>
    @endif
@endsection
