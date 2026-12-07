@extends('layouts.app')

@section('title', 'Receipt '.$sale->reference)

@section('content')
    <x-page-header :title="'Receipt '.$sale->reference" :subtitle="$sale->customer.' · '.\App\Support\Format::date($sale->date, 'M d, Y g:i A')"
        :breadcrumbs="['Sales' => null, 'Sales history' => route('sales.index'), $sale->reference => null]">
        <button onclick="window.print()" class="btn btn-outline-secondary"><i class="bi bi-printer me-1"></i>Print receipt</button>
        <form method="POST" action="{{ route('sales.cancel', $sale->id) }}" data-confirm="Request cancellation of this sale? Owner approval is required.">
            @csrf
            <button class="btn btn-outline-danger"><i class="bi bi-x-circle me-1"></i>Cancel sale</button>
        </form>
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-8">
            <x-card title="Items" flush>
                <x-data-table>
                    <x-slot:head><th>Product</th><th class="ona-num">Qty</th><th class="ona-num">Released</th><th class="ona-num">Pending</th><th class="ona-num">Price</th><th class="ona-num">Total</th></x-slot:head>
                    @foreach ($sale->items as $item)
                        <tr>
                            <td>{{ $item->product }}</td>
                            <td class="ona-num">{{ $item->quantity }}</td>
                            <td class="ona-num">{{ $item->released }}</td>
                            <td class="ona-num">@if ($item->pending)<span class="badge text-bg-warning">{{ $item->pending }}</span>@else 0 @endif</td>
                            <td class="ona-num">@money($item->price)</td>
                            <td class="ona-num">@money($item->total)</td>
                        </tr>
                    @endforeach
                    <x-slot:foot>
                        <tr><td colspan="5" class="text-end">Subtotal</td><td class="ona-num">@money($sale->subtotal)</td></tr>
                        <tr><td colspan="5" class="text-end">Discount</td><td class="ona-num">-@money($sale->discount)</td></tr>
                        <tr><th colspan="5" class="text-end">Total</th><th class="ona-num">@money($sale->subtotal - $sale->discount)</th></tr>
                    </x-slot:foot>
                </x-data-table>
            </x-card>
        </div>
        <div class="col-lg-4">
            <x-card title="Summary">
                <dl class="row mb-0 small">
                    <dt class="col-5">Status</dt><dd class="col-7"><x-status-badge :status="$sale->status" /></dd>
                    <dt class="col-5">Payment</dt><dd class="col-7"><x-status-badge :status="$sale->payment_type" /></dd>
                    <dt class="col-5">Customer</dt><dd class="col-7">{{ $sale->customer }}</dd>
                    <dt class="col-5">Cashier</dt><dd class="col-7">{{ $sale->cashier }}</dd>
                </dl>
            </x-card>
        </div>
    </div>
@endsection
