@extends('layouts.app')

@section('title', 'Purchase orders')

@section('content')
    <x-page-header title="Purchase orders" subtitle="Orders placed with supplier agents and their delivery status."
        :breadcrumbs="['Purchasing' => null, 'Purchase orders' => null]">
        <a href="{{ route('purchasing.orders.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>New purchase order</a>
    </x-page-header>

    <x-card flush>
        <x-slot:actions>
            <x-filter-bar dates placeholder="PO number or supplier">
                <select name="status" class="form-select form-select-sm w-auto" aria-label="Status">
                    <option value="">All statuses</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}">{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-filter-bar>
        </x-slot:actions>

        <x-data-table>
            <x-slot:head><th>PO #</th><th>Supplier</th><th>Order date</th><th>Expected</th><th class="ona-num">Items</th><th class="ona-num">Total</th><th>Status</th></x-slot:head>
            @foreach ($orders as $order)
                <tr>
                    <td><a href="{{ route('purchasing.orders.show', $order->id) }}" class="fw-semibold">{{ $order->reference }}</a></td>
                    <td>{{ $order->supplier }}</td>
                    <td>@date($order->date)</td>
                    <td>@date($order->expected_date)</td>
                    <td class="ona-num">{{ $order->items_count }}</td>
                    <td class="ona-num">@money($order->total)</td>
                    <td><x-status-badge :status="$order->status" /></td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection
