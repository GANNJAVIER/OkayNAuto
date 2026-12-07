@extends('layouts.app')

@section('title', $order->reference)

@section('content')
    <x-page-header :title="$order->reference" :subtitle="$order->supplier.' · '.$order->payment_terms"
        :breadcrumbs="['Purchasing' => null, 'Purchase orders' => route('purchasing.orders.index'), $order->reference => null]">
        <button onclick="window.print()" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>Print</button>
        <a href="{{ route('purchasing.deliveries.create', ['order' => $order->id]) }}" class="btn btn-primary"><i class="bi bi-box-arrow-in-down me-1"></i>Receive delivery</a>
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-8">
            <x-card title="Items" flush>
                <x-data-table>
                    <x-slot:head><th>Product</th><th>Unit</th><th class="ona-num">Ordered</th><th class="ona-num">Received</th><th class="ona-num">Rejected</th><th class="ona-num">Outstanding</th><th class="ona-num">Total</th></x-slot:head>
                    @foreach ($order->items as $item)
                        <tr>
                            <td>{{ $item->product }}</td>
                            <td>{{ $item->unit }}</td>
                            <td class="ona-num">{{ $item->ordered }}</td>
                            <td class="ona-num">{{ $item->received }}</td>
                            <td class="ona-num {{ $item->rejected ? 'text-danger' : '' }}">{{ $item->rejected }}</td>
                            <td class="ona-num">{{ $item->ordered - $item->received }}</td>
                            <td class="ona-num">@money($item->total)</td>
                        </tr>
                    @endforeach
                    <x-slot:foot>
                        <tr><th colspan="6" class="text-end">Total</th><th class="ona-num">@money($order->items->sum('total'))</th></tr>
                    </x-slot:foot>
                </x-data-table>
            </x-card>
        </div>
        <div class="col-lg-4">
            <x-card title="Summary">
                <dl class="row mb-0 small">
                    <dt class="col-5">Status</dt><dd class="col-7"><x-status-badge :status="$order->status" /></dd>
                    <dt class="col-5">Order date</dt><dd class="col-7">@date($order->date)</dd>
                    <dt class="col-5">Expected</dt><dd class="col-7">@date($order->expected_date)</dd>
                    <dt class="col-5">Payment terms</dt><dd class="col-7">{{ $order->payment_terms }}</dd>
                    <dt class="col-5">Notes</dt><dd class="col-7">{{ $order->notes }}</dd>
                </dl>
            </x-card>
        </div>
    </div>
@endsection
