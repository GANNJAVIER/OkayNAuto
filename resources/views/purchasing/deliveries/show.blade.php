@extends('layouts.app')

@section('title', 'Delivery '.$delivery->number)

@use('App\Support\Format')

@section('content')
    <x-page-header :title="'Delivery '.$delivery->number" :subtitle="$delivery->supplier.' · received '.Format::date($delivery->date, 'M d, Y g:i A').' by '.$delivery->received_by"
        :breadcrumbs="['Purchasing' => null, 'Deliveries' => route('purchasing.deliveries.index'), $delivery->number => null]">
        @if ($canReturn)
            @canopen('purchasing.returns.create')
            <a href="{{ route('purchasing.returns.create', ['delivery' => $delivery->number]) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-return-left"></i> Return to supplier</a>
            @endcanopen
        @endif
    </x-page-header>

    @if ($delivery->lines->contains('cost_changed', true))
        <div class="alert alert-warning d-flex gap-3 align-items-start">
            <i class="bi bi-tag fs-4"></i>
            <div>
                <strong>New costs on this delivery.</strong> The product costs below changed from the order, so each product's cost and selling price were updated.
                Sales made before keep their old prices.
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            <x-card flush class="mb-3">
                <div class="d-none d-print-block p-3 border-bottom">
                    <div class="fs-5 fw-bold">{{ config('okaynauto.store.name') }}</div>
                    <div class="fw-semibold text-uppercase mt-2">Receiving report {{ $delivery->number }}</div>
                    <div class="small">Supplier: {{ $delivery->supplier }} · Order: {{ $delivery->order_number }} · Invoice: {{ $delivery->invoice }} · Received: @date($delivery->date, 'M d, Y g:i A') by {{ $delivery->received_by }}</div>
                </div>

                <x-data-table>
                    <x-slot:head>
                        <th>Product</th>
                        <th class="ona-num">Received</th>
                        <th class="ona-num">Accepted</th>
                        <th class="ona-num">Rejected</th>
                        <th class="ona-num">Unit cost</th>
                        <th class="ona-num">Amount</th>
                    </x-slot:head>
                    @foreach ($delivery->lines as $line)
                        <tr>
                            <td>
                                <a href="{{ route('inventory.products.show', $line->product_id) }}" class="text-body fw-semibold">{{ $line->name }}</a>
                                <div class="small text-secondary">{{ $line->sku }} · {{ $line->unit }}</div>
                            </td>
                            <td class="ona-num">{{ $line->received }}</td>
                            <td class="ona-num">{{ $line->accepted }}</td>
                            <td class="ona-num">
                                @if ($line->rejected)
                                    <span class="text-danger fw-semibold">{{ $line->rejected }}</span>
                                    <div class="small text-danger">{{ $line->reject_reason->label() }}</div>
                                @else
                                    <span class="text-secondary">0</span>
                                @endif
                            </td>
                            <td class="ona-num">
                                @money($line->unit_cost)
                                @if ($line->cost_changed)<div class="small text-warning-emphasis">was @money($line->ordered_cost)</div>@endif
                            </td>
                            <td class="ona-num">@money($line->total)</td>
                        </tr>
                    @endforeach
                    <x-slot:foot>
                        <tr class="fw-semibold">
                            <td>Accepted goods</td>
                            <td class="ona-num">{{ $delivery->accepted + $delivery->rejected }}</td>
                            <td class="ona-num">{{ $delivery->accepted }}</td>
                            <td class="ona-num">{{ $delivery->rejected }}</td>
                            <td></td>
                            <td class="ona-num">@money($delivery->goods_value)</td>
                        </tr>
                        @if ($delivery->adjustment != 0)
                            <tr>
                                <td colspan="5">{{ $delivery->adjustment_note ?? 'Adjustment' }}</td>
                                <td class="ona-num">{{ $delivery->adjustment > 0 ? '' : '− ' }}@money(abs($delivery->adjustment))</td>
                            </tr>
                        @endif
                        @if ($delivery->rejected > 0)
                            {{-- Rejected items go back with the agent: on the invoice, but not payable. --}}
                            <tr class="text-secondary">
                                <td colspan="5">{{ $delivery->rejected }} rejected, returned to the agent</td>
                                <td class="ona-num">not payable: @money($delivery->rejected_value)</td>
                            </tr>
                        @endif
                        <tr class="fw-bold">
                            <td colspan="5">Payable to {{ $delivery->supplier }} ({{ $delivery->invoice }})</td>
                            <td class="ona-num fs-5">@money($delivery->invoice_total)</td>
                        </tr>
                    </x-slot:foot>
                </x-data-table>
                @if ($delivery->notes)
                    <div class="px-3 py-2 border-top small"><span class="text-secondary">Notes:</span> {{ $delivery->notes }}</div>
                @endif
                <div class="d-none d-print-flex justify-content-between px-3 pt-5 small">
                    <span>Received by: ______________________</span><span>Delivered by: ______________________</span>
                </div>
            </x-card>
        </div>

        <div class="col-lg-4 d-print-none">
            <x-card title="Summary" class="mb-3">
                <dl class="ona-receipt__meta small mb-0">
                    <dt>Supplier</dt><dd><a href="{{ route('suppliers.show', $delivery->supplier_id) }}">{{ $delivery->supplier }}</a></dd>
                    <dt>Purchase order</dt><dd><a href="{{ route('purchasing.orders.show', $delivery->order_id) }}">{{ $delivery->order_number }}</a></dd>
                    <dt>Invoice</dt>
                    <dd>
                        @if ($delivery->payable_id)
                            <a href="{{ route('suppliers.payables.show', $delivery->payable_id) }}">{{ $delivery->invoice }}</a> in Accounts Payable
                        @else
                            {{ $delivery->invoice }}
                        @endif
                    </dd>
                    <dt>Received</dt><dd>@date($delivery->date, 'M d, Y g:i A')</dd>
                    <dt>Received by</dt><dd>{{ $delivery->received_by }}</dd>
                    <dt>Into stock</dt><dd>{{ $delivery->accepted }} items</dd>
                    @if ($delivery->rejected)
                        <dt>Rejected</dt><dd class="text-danger">{{ $delivery->rejected }} items, sent back with the driver (not billed)</dd>
                    @endif
                </dl>
            </x-card>

            <x-card title="Returned to supplier later" flush>
                @forelse ($returns as $return)
                    <a href="{{ route('purchasing.returns.show', $return->id) }}" class="d-flex justify-content-between align-items-center gap-2 px-3 py-2 border-bottom text-body text-decoration-none">
                        <span>
                            <span class="fw-semibold">{{ $return->number }}</span>
                            <span class="small text-secondary d-block">@date($return->date) · {{ $return->quantity }} × {{ $return->lines->pluck('name')->implode(', ') }}</span>
                        </span>
                        <x-status-badge :status="$return->status" />
                    </a>
                @empty
                    <p class="small text-secondary px-3 py-3 mb-0">Nothing from this delivery was sent back.</p>
                @endforelse
            </x-card>
        </div>
    </div>
@endsection
