@extends('layouts.app')

@section('title', 'Receipt '.$sale->number)

@use('App\Enums\PaymentType')
@use('App\Enums\SaleStatus')
@use('App\Services\Billing\Ledger')
@use('App\Support\Format')

@php
    $cancellable = in_array($sale->status, [SaleStatus::Completed, SaleStatus::PartiallyReleased], true);
    $isCredit = $sale->payment_type === PaymentType::Credit;
@endphp

@section('content')
    <x-page-header :title="'Receipt '.$sale->number" :subtitle="Format::date($sale->date, 'M d, Y g:i A').' · '.$sale->cashier"
        :breadcrumbs="['Sales' => null, 'Sales history' => route('sales.index'), $sale->number => null]">
        @if ($canReturn && \App\Support\Access::route('sales.returns.create'))
            <a href="{{ route('sales.returns.create', ['receipt' => $sale->number]) }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-return-left"></i> Return / exchange</a>
        @endif
        @if ($cancellable && \App\Support\Access::route('sales.cancellation.store'))
            <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancel-sale"><i class="bi bi-x-circle"></i> Request cancellation</button>
        @endif
    </x-page-header>

    {{-- Status banners --}}
    @if ($sale->status === SaleStatus::Cancelled)
        <div class="alert alert-secondary d-flex gap-3 align-items-start">
            <i class="bi bi-x-circle fs-4"></i>
            <div>
                <strong>Cancelled</strong> on @date($sale->cancellation->decided_at, 'M d, Y g:i A') by {{ $sale->cancellation->decided_by }}.
                <div class="small">Reason: {{ $sale->cancellation->reason }} (requested by {{ $sale->cancellation->requested_by }}). It does not count in sales totals.</div>
            </div>
        </div>
    @elseif ($sale->status === SaleStatus::CancelRequested)
        <div class="alert alert-info d-flex flex-wrap gap-3 align-items-center">
            <i class="bi bi-hourglass-split fs-4"></i>
            <div class="flex-grow-1">
                <strong>Cancellation requested</strong> by {{ $sale->cancellation->requested_by }} on @date($sale->cancellation->requested_at, 'M d, Y g:i A').
                <div class="small">Reason: {{ $sale->cancellation->reason }} The sale stands until the owner decides.</div>
            </div>
            @can('approve')
            <div class="d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#reject-cancel">Reject</button>
                <form method="POST" action="{{ route('sales.cancellation.approve', $sale->id) }}"
                    data-confirm-title="Cancel {{ $sale->number }}?" data-confirm-variant="danger" data-confirm="Released items go back to stock{{ $isCredit ? ' and the charge is removed from '.$sale->customer."'s account" : ' and the cash is refunded' }}.">
                    @csrf
                    <button class="btn btn-sm btn-danger">Approve cancellation</button>
                </form>
            </div>
            @endcan
        </div>
    @endif

    <div class="row g-3">
        {{-- The printable receipt --}}
        <div class="col-lg-7">
            <x-card class="ona-receipt">
                <div class="text-center pb-3 mb-3 border-bottom">
                    <div class="fs-5 fw-bold">{{ config('okaynauto.store.name') }}</div>
                    <div class="small text-secondary">{{ config('okaynauto.store.branch') }} · {{ config('okaynauto.store.address') }}</div>
                    <div class="small text-secondary">{{ config('okaynauto.store.contact') }}</div>
                    @if (config('okaynauto.store.tin'))<div class="small text-secondary">TIN {{ config('okaynauto.store.tin') }}</div>@endif
                    <div class="fw-semibold text-uppercase mt-2">{{ $isCredit ? 'Charge sales invoice' : 'Sales receipt' }}</div>
                    @if ($sale->status === SaleStatus::Cancelled)<div class="fw-bold text-danger text-uppercase">Cancelled</div>@endif
                </div>

                <dl class="ona-receipt__meta small">
                    <dt>Receipt no.</dt><dd class="fw-semibold">{{ $sale->number }}</dd>
                    <dt>Date</dt><dd>@date($sale->date, 'M d, Y g:i A')</dd>
                    <dt>Cashier</dt><dd>{{ $sale->cashier }}</dd>
                    <dt>Customer</dt><dd>{{ $sale->customer }}</dd>
                    <dt>Payment</dt><dd>{{ $sale->payment_type->label() }}</dd>
                </dl>

                <table class="table table-sm ona-receipt__lines">
                    <thead>
                        <tr><th>Item</th><th class="ona-num">Qty</th><th class="ona-num">Price</th><th class="ona-num">Amount</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($sale->items as $line)
                            <tr>
                                <td>
                                    {{ $line->name }}
                                    <div class="small text-secondary">{{ $line->sku }}</div>
                                    @if ($line->pending)<div class="small text-warning-emphasis">{{ $line->released }} released, {{ $line->pending }} pending</div>@endif
                                </td>
                                <td class="ona-num">{{ $line->quantity }}</td>
                                <td class="ona-num">@money($line->unit_price)</td>
                                <td class="ona-num">@money($line->total)</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>

                <dl class="ona-receipt__totals">
                    <dt>Subtotal ({{ $sale->item_count }} {{ \Illuminate\Support\Str::plural('item', $sale->item_count) }})</dt><dd>@money($sale->subtotal)</dd>
                    @if ($sale->discount > 0)
                        <dt>Discount <span class="small text-secondary">({{ $sale->discount_reason }})</span></dt><dd>− @money($sale->discount)</dd>
                    @endif
                    <dt class="ona-receipt__grand">Total</dt><dd class="ona-receipt__grand">@money($sale->total)</dd>
                    @if ($isCredit)
                        <dt>Charged to account</dt><dd>{{ $sale->customer }}</dd>
                    @else
                        <dt>Cash received</dt><dd>@money($sale->tendered)</dd>
                        <dt>Change</dt><dd>@money($sale->change)</dd>
                    @endif
                </dl>

                @if ($sale->pending_qty)
                    <p class="small border rounded p-2 mb-2">
                        <strong>Pending items:</strong> {{ $sale->pending_qty }} paid but not yet released. Bring this receipt to claim them when stock arrives.
                    </p>
                @endif

                <p class="small text-center text-secondary mb-0">
                    @if ($isCredit)
                        Billed on the {{ \Illuminate\Support\Carbon::parse($sale->date)->format('F Y') }} statement of account, due @date(Ledger::dueDate(substr($sale->date, 0, 10))).<br>
                    @endif
                    Thank you! Items may be returned within {{ config('okaynauto.return_days') }} days with this receipt.
                </p>
            </x-card>
        </div>

        {{-- Side panels (not printed) --}}
        <div class="col-lg-5 d-print-none">
            @if ($sale->status === SaleStatus::PartiallyReleased)
                <x-card title="Release pending items" class="mb-3 border-warning">
                    <form method="POST" action="{{ route('sales.release', $sale->id) }}">
                        @csrf
                        <p class="small text-secondary">The customer already paid for these. Release what is in stock when they come back with the receipt.</p>
                        @error('release')<div class="alert alert-danger small py-2">{{ $message }}</div>@enderror
                        @foreach ($sale->items->where('pending', '>', 0) as $line)
                            <div class="d-flex align-items-center gap-3 mb-2">
                                <div class="flex-grow-1">
                                    <div class="fw-semibold">{{ $line->name }}</div>
                                    <div class="small {{ $line->releasable ? 'text-success' : 'text-danger' }}">
                                        {{ $line->pending }} pending · {{ $line->stock }} in stock
                                        {{ $line->releasable ? '· can release '.$line->releasable : '· waiting for stock' }}
                                    </div>
                                </div>
                                <input type="number" name="release[{{ $line->product_id }}]" value="{{ old("release.{$line->product_id}", $line->releasable) }}"
                                    min="0" max="{{ $line->releasable }}" @disabled(! $line->releasable)
                                    @class(['form-control form-control-sm text-end', 'is-invalid' => $errors->has("release.{$line->product_id}")]) style="width: 5.5rem"
                                    aria-label="Release {{ $line->name }}">
                            </div>
                            @error("release.{$line->product_id}")<div class="small text-danger mb-2">{{ $message }}</div>@enderror
                        @endforeach
                        <button class="btn btn-warning w-100 mt-2" @disabled($sale->items->sum('releasable') === 0)>
                            <i class="bi bi-box-arrow-right"></i> Release to customer
                        </button>
                    </form>
                </x-card>
            @endif

            <x-card title="Summary" class="mb-3">
                <dl class="ona-receipt__meta small mb-0">
                    <dt>Status</dt><dd><x-status-badge :status="$sale->status" /></dd>
                    <dt>Payment</dt><dd><x-status-badge :status="$sale->payment_type" /></dd>
                    @if ($sale->customer_id)
                        <dt>Customer</dt><dd>@canopen('billing.customers.show')<a href="{{ route('billing.customers.show', $sale->customer_id) }}">{{ $sale->customer }}</a>@else<span>{{ $sale->customer }}</span>@endcanopen</dd>
                    @endif
                    @if ($isCredit)
                        <dt>Statement</dt><dd>@canopen('billing.statements.show')<a href="{{ route('billing.statements.show', ['customer' => $sale->customer_id, 'type' => 'final', 'month' => substr($sale->date, 0, 7)]) }}">{{ \Illuminate\Support\Carbon::parse($sale->date)->format('F Y') }} SOA</a>@else<span>{{ \Illuminate\Support\Carbon::parse($sale->date)->format('F Y') }} SOA</span>@endcanopen</dd>
                    @endif
                    @if ($sale->discount > 0)
                        <dt>Discount</dt><dd>@money($sale->discount), approved by {{ $sale->discount_approved_by }}</dd>
                    @endif
                    {{-- Cost and profit: owner only (Roles & Permissions: "See product costs"). --}}
                    @can('inventory_costs')
                    <dt>Cost</dt><dd>@money($sale->cost)</dd>
                    <dt>Gross profit</dt>
                    <dd class="fw-semibold {{ $sale->profit >= 0 ? 'text-success' : 'text-danger' }}">
                        @money($sale->profit)
                        @if ($sale->total > 0)<span class="text-secondary fw-normal">({{ number_format($sale->profit / $sale->total * 100, 1) }}%)</span>@endif
                    </dd>
                    @endcan
                </dl>
            </x-card>

            <x-card title="Returns and exchanges" flush class="mb-3">
                @forelse ($returns as $return)
                    <a href="{{ route('sales.returns.show', $return->id) }}" class="d-flex justify-content-between px-3 py-2 border-bottom text-body text-decoration-none">
                        <span>
                            <span class="fw-semibold">{{ $return->number }}</span>
                            <span class="small text-secondary d-block">@date($return->date) · {{ $return->items->pluck('name')->implode(', ') }}</span>
                        </span>
                        <span class="text-end small">
                            @if ($return->refund_total > 0)Refund @money($return->refund_total)@else Exchange @endif
                        </span>
                    </a>
                @empty
                    <p class="small text-secondary px-3 py-3 mb-0">No items returned from this sale.</p>
                @endforelse
            </x-card>

            <x-card title="History">
                <ul class="list-unstyled small mb-0 ona-timeline">
                    @foreach ($sale->history as $entry)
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
    @if ($cancellable)
        <x-modal id="cancel-sale" title="Request cancellation of {{ $sale->number }}">
            <form method="POST" action="{{ route('sales.cancellation.store', $sale->id) }}" id="cancel-sale-form">
                @csrf
                <input type="hidden" name="_modal" value="cancel-sale">
                <p>The sale is not deleted. The owner approves or rejects the cancellation, and both are kept in the audit trail.</p>
                <p class="small text-secondary">
                    If the customer only brought items back, use <a href="{{ route('sales.returns.create', ['receipt' => $sale->number]) }}">Return / exchange</a> instead.
                </p>
                <x-form.textarea name="reason" id="cancel-reason" label="Reason" rows="2" required placeholder="Why should this sale be cancelled?" />
            </form>
            <x-slot:footer>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep the sale</button>
                <button type="submit" form="cancel-sale-form" class="btn btn-danger">Request cancellation</button>
            </x-slot:footer>
        </x-modal>
    @endif

    @if ($sale->status === SaleStatus::CancelRequested)
        <x-modal id="reject-cancel" title="Reject the cancellation of {{ $sale->number }}">
            <form method="POST" action="{{ route('sales.cancellation.reject', $sale->id) }}" id="reject-cancel-form">
                @csrf
                <input type="hidden" name="_modal" value="reject-cancel">
                <p>The sale stays as it is. Tell the cashier why.</p>
                <x-form.textarea name="reason" id="reject-reason" label="Reason" rows="2" required placeholder="e.g. Process it as a return instead." />
            </form>
            <x-slot:footer>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Back</button>
                <button type="submit" form="reject-cancel-form" class="btn btn-primary">Reject cancellation</button>
            </x-slot:footer>
        </x-modal>
    @endif

    <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
@endpush

