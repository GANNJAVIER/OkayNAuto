@extends('layouts.app')

@section('title', 'Supplier return '.$return->number)

@use('App\Enums\SupplierReturnStatus')
@use('App\Support\Format')

@section('content')
    <x-page-header :title="'Supplier return '.$return->number" :subtitle="$return->supplier.' · '.Format::date($return->date, 'M d, Y g:i A').' · '.$return->returned_by"
        :breadcrumbs="['Purchasing' => null, 'Supplier returns' => route('purchasing.returns.index'), $return->number => null]">
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Print return slip</button>
        @if ($return->status === SupplierReturnStatus::AwaitingReplacement)
            <form method="POST" action="{{ route('purchasing.returns.replaced', $return->id) }}" class="d-inline"
                data-confirm="The replacement goes into stock." data-confirm-title="Did the replacement arrive?" data-confirm-variant="success">
                @csrf
                <button class="btn btn-success"><i class="bi bi-box-arrow-in-down"></i> Replacement received</button>
            </form>
        @endif
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-8">
            <x-card flush>
                <div class="d-none d-print-block p-3 border-bottom">
                    <div class="fs-5 fw-bold">{{ config('okaynauto.store.name') }}</div>
                    <div class="fw-semibold text-uppercase mt-2">Return to supplier {{ $return->number }}</div>
                    <div class="small">To: {{ $return->supplier }} · Delivery {{ $return->delivery_number }} · Invoice {{ $return->invoice }} · @date($return->date)</div>
                </div>
                <x-data-table>
                    <x-slot:head><th>Product</th><th class="ona-num">Quantity</th><th class="ona-num">Unit cost</th><th class="ona-num">Amount</th></x-slot:head>
                    @foreach ($return->lines as $line)
                        <tr>
                            <td><div class="fw-semibold">{{ $line->name }}</div><div class="small text-secondary">{{ $line->sku }}</div></td>
                            <td class="ona-num">{{ $line->quantity }}</td>
                            <td class="ona-num">@money($line->unit_cost)</td>
                            <td class="ona-num">@money($line->total)</td>
                        </tr>
                    @endforeach
                    <x-slot:foot>
                        <tr class="fw-semibold"><td>Total</td><td class="ona-num">{{ $return->quantity }}</td><td></td><td class="ona-num">@money($return->value)</td></tr>
                    </x-slot:foot>
                </x-data-table>
                <div class="px-3 py-2 border-top small"><span class="text-secondary">Reason:</span> {{ $return->reason }}</div>
                <div class="d-none d-print-flex justify-content-between px-3 pt-5 small">
                    <span>Released by: ______________________</span><span>Received by (supplier): ______________________</span>
                </div>
            </x-card>
        </div>
        <div class="col-lg-4 d-print-none">
            <x-card title="Summary">
                <dl class="ona-receipt__meta small mb-0">
                    <dt>Status</dt><dd><x-status-badge :status="$return->status" /></dd>
                    <dt>Supplier</dt><dd><a href="{{ route('suppliers.show', $return->supplier_id) }}">{{ $return->supplier }}</a></dd>
                    <dt>Delivery</dt><dd><a href="{{ route('purchasing.deliveries.show', $return->delivery_id) }}">{{ $return->delivery_number }}</a></dd>
                    <dt>Order</dt><dd><a href="{{ route('purchasing.orders.show', $return->order_id) }}">{{ $return->order_number }}</a></dd>
                    <dt>Resolution</dt>
                    <dd>
                        @if ($return->resolution === 'credit')
                            Credited against {{ $return->invoice }}
                        @else
                            Supplier replaces the items
                            @if ($return->replaced_at)<div class="text-success">Replacement received @date($return->replaced_at)</div>@endif
                        @endif
                    </dd>
                    <dt>Stock</dt><dd>{{ $return->quantity }} out on @date($return->date)@if ($return->replaced_at), {{ $return->quantity }} back in on @date($return->replaced_at)@endif</dd>
                </dl>
            </x-card>
        </div>
    </div>
@endsection
