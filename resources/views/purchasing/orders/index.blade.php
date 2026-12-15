@extends('layouts.app')

@section('title', 'Purchase orders')

@use('App\Enums\PurchaseOrderStatus')
@use('App\Support\Format')
@use('Illuminate\Support\Str')

@php
    $quickFilters = [
        'All' => [],
        'Awaiting delivery' => ['status' => PurchaseOrderStatus::Ordered->value],
        'Partially delivered' => ['status' => PurchaseOrderStatus::PartiallyReceived->value],
        'Delivered' => ['status' => PurchaseOrderStatus::Received->value],
        'Closed short' => ['status' => PurchaseOrderStatus::Closed->value],
        'Cancelled' => ['status' => PurchaseOrderStatus::Cancelled->value],
    ];
@endphp

@section('content')
    <x-page-header title="Purchase orders" subtitle="What was ordered from each supplier and how much of it has arrived. Orders are never deleted."
        :breadcrumbs="['Purchasing' => null, 'Purchase orders' => null]">
        @include('partials.preview-states')
        @canopen('purchasing.deliveries.create')
        <a href="{{ route('purchasing.deliveries.create') }}" class="btn btn-outline-secondary"><i class="bi bi-box-arrow-in-down"></i> Receive delivery</a>
        @endcanopen
        @canopen('purchasing.orders.create')
        <a href="{{ route('purchasing.orders.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> New purchase order</a>
        @endcanopen
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Open orders" :value="$summary['open']" icon="cart" variant="primary"
                :hint="$summary['partial'].' partially delivered'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Still to arrive" :value="Format::money($summary['awaiting'])" icon="hourglass-split" variant="warning"
                :hint="$summary['awaiting_items'].' '.Str::plural('item', $summary['awaiting_items']).' at the ordered cost'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Received this month" :value="Format::money($summary['received_month'])" icon="truck" variant="success"
                :hint="$summary['deliveries_month'].' '.Str::plural('delivery', $summary['deliveries_month']).', by invoice total'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Late orders" :value="$summary['late']" icon="clock-history" :variant="$summary['late'] ? 'danger' : 'secondary'"
                hint="Open past the expected date" />
        </div>
    </div>

    @if ($loadError)
        @include('partials.load-error', ['what' => 'purchase orders'])
    @else
        <ul class="nav nav-pills mb-3 d-print-none">
            @foreach ($quickFilters as $label => $query)
                <li class="nav-item">
                    <a @class(['nav-link py-1 px-3', 'active' => request('status') == ($query['status'] ?? null)]) href="{{ route('purchasing.orders.index', $query) }}">{{ $label }}</a>
                </li>
            @endforeach
        </ul>

        <x-card flush>
            <div class="px-3 py-2 border-bottom d-print-none">
                <x-filter-bar placeholder="PO or DR no., supplier or product…">
                    <input type="hidden" name="status" value="{{ request('status') }}">
                    <select name="supplier" class="form-select form-select-sm w-auto" aria-label="Supplier">
                        <option value="">All suppliers</option>
                        @foreach ($suppliers as $id => $name)
                            <option value="{{ $id }}" @selected(request('supplier') == $id)>{{ $name }}</option>
                        @endforeach
                    </select>
                    @if ($filtered)
                        <a href="{{ route('purchasing.orders.index') }}" class="btn btn-sm btn-link">Clear</a>
                    @endif
                </x-filter-bar>
            </div>

            <x-data-table>
                <x-slot:head>
                    <th>Order</th>
                    <th>Supplier</th>
                    <th>Expected</th>
                    <th class="ona-num">Ordered</th>
                    <th class="ona-num">Received</th>
                    <th class="ona-num">Outstanding</th>
                    <th class="ona-num">Order total</th>
                    <th>Status</th>
                    <th class="text-end"><span class="visually-hidden">Actions</span></th>
                </x-slot:head>

                @forelse ($orders as $order)
                    <tr @class(['text-secondary' => $order->status === PurchaseOrderStatus::Cancelled])>
                        <td class="text-nowrap">
                            <a href="{{ route('purchasing.orders.show', $order->id) }}" class="fw-semibold">{{ $order->number }}</a>
                            <div class="small text-secondary">@date($order->date)</div>
                        </td>
                        <td>
                            <a href="{{ route('suppliers.show', $order->supplier_id) }}" class="text-body">{{ $order->supplier }}</a>
                            <div class="small text-secondary">{{ $order->lines->count() }} {{ Str::plural('product', $order->lines->count()) }}</div>
                        </td>
                        <td class="text-nowrap">
                            @date($order->expected)
                            @if ($order->late)
                                <div class="small text-danger">Late</div>
                            @endif
                        </td>
                        <td class="ona-num">{{ $order->ordered_qty }}</td>
                        <td class="ona-num">
                            {{ $order->accepted_qty }}
                            @if ($order->rejected_qty)<div class="small text-danger">{{ $order->rejected_qty }} rejected</div>@endif
                        </td>
                        <td class="ona-num">
                            @if ($order->outstanding_qty)<span class="fw-semibold text-warning-emphasis">{{ $order->outstanding_qty }}</span>@else<span class="text-secondary">0</span>@endif
                        </td>
                        <td class="ona-num fw-semibold">@money($order->ordered_value)</td>
                        <td><x-status-badge :status="$order->status" /></td>
                        <td class="text-end text-nowrap">
                            @if ($order->status->isOpen())
                                @canopen('purchasing.deliveries.create')
                                <a href="{{ route('purchasing.deliveries.create', ['order' => $order->id]) }}" class="btn btn-sm btn-outline-primary">Receive</a>
                                @endcanopen
                            @endif
                            <a href="{{ route('purchasing.orders.show', $order->id) }}" class="btn btn-sm btn-light" aria-label="View {{ $order->number }}"><i class="bi bi-chevron-right"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9">
                            @if ($filtered)
                                <x-empty-state icon="search" title="No purchase orders match your filters">
                                    <a href="{{ route('purchasing.orders.index') }}">Clear the filters</a> to see every order.
                                </x-empty-state>
                            @else
                                <x-empty-state icon="cart" title="No purchase orders yet">
                                    @canopen('purchasing.orders.create')<a href="{{ route('purchasing.orders.create') }}">Create the first order</a>@else<span>Create the first order</span>@endcanopen. Deliveries are received against it.
                                </x-empty-state>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </x-data-table>
            <x-pagination :items="$orders" noun="purchase order" />
        </x-card>
    @endif
@endsection
