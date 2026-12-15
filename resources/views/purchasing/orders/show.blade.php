@extends('layouts.app')

@section('title', 'Purchase order '.$order->number)

@use('App\Enums\PurchaseOrderStatus')
@use('App\Support\Format')

@php($isOrdered = $order->status === PurchaseOrderStatus::Ordered)

@section('content')
    <x-page-header :title="'Purchase order '.$order->number" :subtitle="$order->supplier.' · ordered '.Format::date($order->date).' by '.$order->ordered_by"
        :breadcrumbs="['Purchasing' => null, 'Purchase orders' => route('purchasing.orders.index'), $order->number => null]">
        @if ($order->status->isOpen())
            @canopen('purchasing.orders.cancel')
            <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancel-order">
                <i class="bi bi-x-circle"></i> {{ $isOrdered ? 'Cancel order' : 'Close the rest' }}
            </button>
            @endcanopen
            @canopen('purchasing.deliveries.create')
            <a href="{{ route('purchasing.deliveries.create', ['order' => $order->id]) }}" class="btn btn-primary"><i class="bi bi-box-arrow-in-down"></i> Receive delivery</a>
            @endcanopen
        @endif
    </x-page-header>

    @if ($order->cancellation)
        <div class="alert alert-secondary d-flex gap-3 align-items-start">
            <i class="bi bi-x-circle fs-4"></i>
            <div>
                <strong>{{ $order->status === PurchaseOrderStatus::Cancelled ? 'Cancelled' : 'Closed short' }}</strong>
                on @date($order->cancellation->at, 'M d, Y g:i A') by {{ $order->cancellation->by }}.
                <div class="small">Reason: {{ $order->cancellation->reason }}@if ($order->cancelled_qty) {{ $order->cancelled_qty }} items will not be delivered.@endif</div>
            </div>
        </div>
    @elseif ($order->late)
        <div class="alert alert-danger d-flex gap-3 align-items-center">
            <i class="bi bi-clock-history fs-4"></i>
            <div>Expected on @date($order->expected). {{ $order->outstanding_qty }} items have not arrived; follow up with {{ $order->supplier }}.</div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-8">
            <x-card flush class="mb-3">
                {{-- Printed header --}}
                <div class="d-none d-print-block p-3 border-bottom">
                    <div class="fs-5 fw-bold">{{ config('okaynauto.store.name') }}</div>
                    <div class="small">{{ config('okaynauto.store.address') }} · {{ config('okaynauto.store.contact') }}</div>
                    <div class="fw-semibold text-uppercase mt-2">Purchase order {{ $order->number }}</div>
                    <div class="small">To: {{ $order->supplier }} · Date: @date($order->date) · Deliver by: @date($order->expected) · Terms: {{ $order->payment_term->label() }}</div>
                </div>

                <x-data-table>
                    <x-slot:head>
                        <th>Product</th>
                        <th class="ona-num">Ordered</th>
                        <th class="ona-num d-print-none">Accepted</th>
                        <th class="ona-num d-print-none">Rejected</th>
                        <th class="ona-num d-print-none">Outstanding</th>
                        <th class="ona-num">Unit cost</th>
                        <th class="ona-num">Amount</th>
                    </x-slot:head>
                    @foreach ($order->lines as $line)
                        <tr>
                            <td>
                                <a href="{{ route('inventory.products.show', $line->product_id) }}" class="text-body fw-semibold">{{ $line->name }}</a>
                                <div class="small text-secondary">{{ $line->sku }} · {{ $line->unit }}</div>
                            </td>
                            <td class="ona-num">{{ $line->quantity }}</td>
                            <td class="ona-num d-print-none">{{ $line->accepted }}</td>
                            <td class="ona-num d-print-none">@if ($line->rejected)<span class="text-danger">{{ $line->rejected }}</span>@else<span class="text-secondary">0</span>@endif</td>
                            <td class="ona-num d-print-none">
                                @if ($line->outstanding)<span class="fw-semibold text-warning-emphasis">{{ $line->outstanding }}</span>
                                @elseif ($line->cancelled)<span class="text-secondary">{{ $line->cancelled }} cancelled</span>
                                @else<span class="text-success"><i class="bi bi-check-lg"></i></span>@endif
                            </td>
                            <td class="ona-num">@money($line->unit_cost)</td>
                            <td class="ona-num">@money($line->total)</td>
                        </tr>
                    @endforeach
                    <x-slot:foot>
                        <tr class="fw-semibold">
                            <td>Total</td>
                            <td class="ona-num">{{ $order->ordered_qty }}</td>
                            <td class="ona-num d-print-none">{{ $order->accepted_qty }}</td>
                            <td class="ona-num d-print-none">{{ $order->rejected_qty }}</td>
                            <td class="ona-num d-print-none">{{ $order->outstanding_qty }}</td>
                            <td></td>
                            <td class="ona-num">@money($order->ordered_value)</td>
                        </tr>
                    </x-slot:foot>
                </x-data-table>
                @if ($order->notes)
                    <div class="px-3 py-2 border-top small"><span class="text-secondary">Notes:</span> {{ $order->notes }}</div>
                @endif
            </x-card>

            <x-card title="Deliveries" flush class="mb-3 d-print-none">
                <x-data-table>
                    <x-slot:head>
                        <th>Delivery</th>
                        <th>Supplier invoice</th>
                        <th class="ona-num">Accepted</th>
                        <th class="ona-num">Rejected</th>
                        <th class="ona-num">Invoice total</th>
                        <th>Received by</th>
                    </x-slot:head>
                    @forelse ($order->deliveries as $delivery)
                        <tr>
                            <td><a href="{{ route('purchasing.deliveries.show', $delivery->id) }}" class="fw-semibold">{{ $delivery->number }}</a>
                                <div class="small text-secondary">@date($delivery->date, 'M d, Y g:i A')</div></td>
                            <td>
                                @if ($delivery->payable_id)
                                    <a href="{{ route('suppliers.payables.show', $delivery->payable_id) }}">{{ $delivery->invoice }}</a>
                                @else
                                    {{ $delivery->invoice }}
                                @endif
                            </td>
                            <td class="ona-num">{{ $delivery->accepted }}</td>
                            <td class="ona-num">@if ($delivery->rejected)<span class="text-danger">{{ $delivery->rejected }}</span>@else<span class="text-secondary">0</span>@endif</td>
                            <td class="ona-num">@money($delivery->invoice_total)</td>
                            <td class="small">{{ $delivery->received_by }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6">
                            <x-empty-state icon="truck" title="Nothing delivered yet">
                                @if ($order->status->isOpen())
                                    When the supplier arrives, @canopen('purchasing.deliveries.create')<a href="{{ route('purchasing.deliveries.create', ['order' => $order->id]) }}">receive the delivery</a>@else<span>receive the delivery</span>@endcanopen.
                                @else
                                    This order was cancelled before anything arrived.
                                @endif
                            </x-empty-state>
                        </td></tr>
                    @endforelse
                </x-data-table>
            </x-card>
        </div>

        <div class="col-lg-4 d-print-none">
            <x-card title="Summary" class="mb-3">
                <dl class="ona-receipt__meta small mb-0">
                    <dt>Status</dt><dd><x-status-badge :status="$order->status" /></dd>
                    <dt>Supplier</dt><dd><a href="{{ route('suppliers.show', $order->supplier_id) }}">{{ $order->supplier }}</a></dd>
                    <dt>Payment terms</dt><dd>{{ $order->payment_term->label() }}</dd>
                    <dt>Ordered</dt><dd>@date($order->date) by {{ $order->ordered_by }}</dd>
                    <dt>Expected</dt><dd>@date($order->expected)</dd>
                    <dt>Order total</dt><dd>@money($order->ordered_value)</dd>
                    <dt>Invoiced</dt><dd>@money($order->invoiced)</dd>
                    @if ($order->outstanding_qty)
                        <dt>Still to arrive</dt><dd class="fw-semibold text-warning-emphasis">{{ $order->outstanding_qty }} items, @money($order->outstanding_value)</dd>
                    @endif
                </dl>
            </x-card>

            <x-card title="Supplier returns" flush class="mb-3">
                @forelse ($returns as $return)
                    <a href="{{ route('purchasing.returns.show', $return->id) }}" class="d-flex justify-content-between align-items-center gap-2 px-3 py-2 border-bottom text-body text-decoration-none">
                        <span>
                            <span class="fw-semibold">{{ $return->number }}</span>
                            <span class="small text-secondary d-block">@date($return->date) · {{ $return->lines->pluck('name')->implode(', ') }}</span>
                        </span>
                        <x-status-badge :status="$return->status" />
                    </a>
                @empty
                    <p class="small text-secondary px-3 py-3 mb-0">Nothing from this order was sent back.</p>
                @endforelse
            </x-card>

            <x-card title="History">
                <ul class="list-unstyled small mb-0 ona-timeline">
                    @foreach ($order->history as $entry)
                        <li>
                            <i class="bi bi-{{ $entry->icon }}"></i>
                            <div>
                                <div>{{ $entry->text }}</div>
                                <div class="text-secondary">@date($entry->at, 'M d, Y g:i A') · {{ $entry->by }}</div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>
    </div>
@endsection

@push('modals')
    @if ($order->status->isOpen())
        <x-modal id="cancel-order" :title="($isOrdered ? 'Cancel ' : 'Close the rest of ').$order->number">
            <form method="POST" action="{{ route('purchasing.orders.cancel', $order->id) }}" id="cancel-order-form">
                @csrf
                <input type="hidden" name="_modal" value="cancel-order">
                @if ($isOrdered)
                    <p>Nothing has arrived. The order is kept for the record, marked cancelled.</p>
                @else
                    <p>{{ $order->outstanding_qty }} items have not arrived. They will no longer be expected; what was delivered stays as it is.</p>
                @endif
                <x-form.textarea name="reason" id="cancel-order-reason" label="Reason" rows="2" required placeholder="e.g. Supplier is out of stock until January." />
            </form>
            <x-slot:footer>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep the order</button>
                <button type="submit" form="cancel-order-form" class="btn btn-danger">{{ $isOrdered ? 'Cancel order' : 'Close the rest' }}</button>
            </x-slot:footer>
        </x-modal>
    @endif
    <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
@endpush
