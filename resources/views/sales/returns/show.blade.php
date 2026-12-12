@extends('layouts.app')

@section('title', 'Return '.$return->number)

@use('App\Enums\ReturnResolution')

@section('content')
    <x-page-header :title="'Return '.$return->number" :subtitle="\App\Support\Format::date($return->date, 'M d, Y g:i A').' · '.$return->processed_by"
        :breadcrumbs="['Sales' => null, 'Returns & exchanges' => route('sales.returns.index'), $return->number => null]">
        <a href="{{ route('sales.show', $return->sale_id) }}" class="btn btn-outline-secondary"><i class="bi bi-receipt"></i> Receipt {{ $return->sale_number }}</a>
        <button type="button" class="btn btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> Print return slip</button>
    </x-page-header>

    <div class="row">
        <div class="col-lg-8">
            <x-card class="ona-receipt">
                <div class="text-center pb-3 mb-3 border-bottom">
                    <div class="fs-5 fw-bold">{{ config('okaynauto.store.name') }}</div>
                    <div class="small text-secondary">{{ config('okaynauto.store.branch') }} · {{ config('okaynauto.store.address') }}</div>
                    <div class="fw-semibold text-uppercase mt-2">Return slip</div>
                </div>

                <dl class="ona-receipt__meta small">
                    <dt>Return no.</dt><dd class="fw-semibold">{{ $return->number }}</dd>
                    <dt>Date</dt><dd>@date($return->date, 'M d, Y g:i A')</dd>
                    <dt>Original receipt</dt><dd>{{ $return->sale_number }} (@date($sale->date))</dd>
                    <dt>Customer</dt><dd>{{ $return->customer }}</dd>
                    <dt>Processed by</dt><dd>{{ $return->processed_by }}</dd>
                    <dt>Reason</dt><dd>{{ $return->reason }}</dd>
                </dl>

                <div class="table-responsive">{{-- five columns: scrolls on a phone, fits on paper --}}
                <table class="table table-sm ona-receipt__lines">
                    <thead>
                        <tr><th>Item</th><th class="ona-num">Qty</th><th>Condition</th><th>Customer got</th><th class="ona-num">Refund</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($return->items as $item)
                            <tr>
                                <td>{{ $item->name }}<div class="small text-secondary">{{ $item->sku }} · paid @money($item->unit_price) each</div></td>
                                <td class="ona-num">{{ $item->quantity }}</td>
                                <td><x-status-badge :status="$item->condition" /></td>
                                <td>{{ $item->resolution === ReturnResolution::Exchange ? 'Same item in exchange' : 'Refund' }}</td>
                                <td class="ona-num">{{ $item->amount > 0 ? \App\Support\Format::money($item->amount) : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                </div>

                <dl class="ona-receipt__totals">
                    <dt class="ona-receipt__grand">Refund</dt><dd class="ona-receipt__grand">@money($return->refund_total)</dd>
                    @if ($return->refund_total > 0)<dt>Paid as</dt><dd>{{ $return->refund_method }}</dd>@endif
                    <dt>Back to stock</dt><dd>{{ $return->restocked }}</dd>
                    <dt>Set aside (damaged)</dt><dd>{{ $return->set_aside }}</dd>
                </dl>

                <div class="row mt-5 small text-center">
                    <div class="col-6"><div class="border-top pt-1">Customer signature</div></div>
                    <div class="col-6"><div class="border-top pt-1">Processed by</div></div>
                </div>
            </x-card>
        </div>
    </div>
@endsection
