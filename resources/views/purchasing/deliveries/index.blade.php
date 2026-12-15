@extends('layouts.app')

@section('title', 'Deliveries')

@use('App\Support\Format')
@use('Illuminate\Support\Str')

@section('content')
    <x-page-header title="Deliveries" subtitle="Purchase history: every delivery received, what was accepted and rejected, and the supplier's invoice."
        :breadcrumbs="['Purchasing' => null, 'Deliveries' => null]">
        @include('partials.preview-states')
        @canopen('purchasing.returns.create')
        <a href="{{ route('purchasing.returns.create') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-return-left"></i> Return to supplier</a>
        @endcanopen
        @canopen('purchasing.deliveries.create')
        <a href="{{ route('purchasing.deliveries.create') }}" class="btn btn-primary"><i class="bi bi-box-arrow-in-down"></i> Receive delivery</a>
        @endcanopen
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Received this month" :value="Format::money($summary['received_month'])" icon="truck" variant="success"
                :hint="$summary['deliveries_month'].' '.Str::plural('delivery', $summary['deliveries_month'])" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Open orders" :value="$summary['open']" icon="cart" variant="primary"
                :hint="$summary['awaiting_items'].' items still to arrive'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Items rejected" :value="$deliveries->sum('rejected')" icon="x-octagon" variant="danger"
                hint="In the deliveries listed; sent back with the driver" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Late orders" :value="$summary['late']" icon="clock-history" :variant="$summary['late'] ? 'danger' : 'secondary'"
                hint="Open past the expected date" />
        </div>
    </div>

    @if ($loadError)
        @include('partials.load-error', ['what' => 'deliveries'])
    @else
        <x-card flush>
            <div class="px-3 py-2 border-bottom d-print-none">
                <x-filter-bar dates placeholder="DR, PO or invoice no., supplier or product…">
                    <select name="supplier" class="form-select form-select-sm w-auto" aria-label="Supplier">
                        <option value="">All suppliers</option>
                        @foreach ($suppliers as $id => $name)
                            <option value="{{ $id }}" @selected(request('supplier') == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                    <div class="form-check form-check-inline small mb-0">
                        <input class="form-check-input" type="checkbox" name="rejects" value="1" id="rejects" @checked(request('rejects'))>
                        <label class="form-check-label" for="rejects">With rejects</label>
                    </div>
                    @if ($filtered)
                        <a href="{{ route('purchasing.deliveries.index') }}" class="btn btn-sm btn-link">Clear</a>
                    @endif
                </x-filter-bar>
            </div>

            <x-data-table>
                <x-slot:head>
                    <th>Delivery</th>
                    <th>Supplier</th>
                    <th>Order</th>
                    <th>Invoice</th>
                    <th class="ona-num">Accepted</th>
                    <th class="ona-num">Rejected</th>
                    <th class="ona-num">Payable</th>
                    <th>Received by</th>
                    <th class="text-end d-print-none"><span class="visually-hidden">Open</span></th>
                </x-slot:head>

                @forelse ($rows as $delivery)
                    <tr>
                        <td class="text-nowrap">
                            <span class="fw-semibold">{{ $delivery->number }}</span>
                            <div class="small text-secondary">@date($delivery->date, 'M d, Y g:i A')</div>
                        </td>
                        <td><a href="{{ route('suppliers.show', $delivery->supplier_id) }}" class="text-body">{{ $delivery->supplier }}</a></td>
                        <td><a href="{{ route('purchasing.orders.show', $delivery->order_id) }}">{{ $delivery->order_number }}</a></td>
                        <td>
                            @if ($delivery->payable_id)
                                <a href="{{ route('suppliers.payables.show', $delivery->payable_id) }}" class="text-body">{{ $delivery->invoice }}</a>
                            @else
                                {{ $delivery->invoice }}
                            @endif
                        </td>
                        <td class="ona-num">{{ $delivery->accepted }}</td>
                        <td class="ona-num">@if ($delivery->rejected)<span class="text-danger fw-semibold">{{ $delivery->rejected }}</span>@else<span class="text-secondary">0</span>@endif</td>
                        <td class="ona-num fw-semibold">@money($delivery->invoice_total)</td>
                        <td class="small">{{ $delivery->received_by }}</td>
                        <td class="text-end d-print-none"><a href="{{ route('purchasing.deliveries.show', $delivery->id) }}" class="btn btn-sm btn-outline-secondary text-nowrap" aria-label="View delivery {{ $delivery->number }}">View delivery</a></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9">
                            @if ($filtered)
                                <x-empty-state icon="search" title="No deliveries match your filters">
                                    <a href="{{ route('purchasing.deliveries.index') }}">Clear the filters</a> to see every delivery.
                                </x-empty-state>
                            @else
                                <x-empty-state icon="truck" title="No deliveries yet">
                                    Deliveries are received against a <a href="{{ route('purchasing.orders.index') }}">purchase order</a>.
                                </x-empty-state>
                            @endif
                        </td>
                    </tr>
                @endforelse

                @if ($deliveries->isNotEmpty())
                    <x-slot:foot>
                        <tr class="fw-semibold">
                            <td colspan="4">Total, all pages ({{ $deliveries->count() }} {{ Str::plural('delivery', $deliveries->count()) }})</td>
                            <td class="ona-num">{{ $deliveries->sum('accepted') }}</td>
                            <td class="ona-num">{{ $deliveries->sum('rejected') }}</td>
                            <td class="ona-num">@money($deliveries->sum('invoice_total'))</td>
                            <td></td>
                            <td class="d-print-none"></td>
                        </tr>
                    </x-slot:foot>
                @endif
            </x-data-table>
            <x-pagination :items="$rows" noun="delivery" />
        </x-card>
    @endif
@endsection
