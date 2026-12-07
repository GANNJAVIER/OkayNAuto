@extends('layouts.app')

@section('title', 'New sale')

@section('content')
    <x-page-header title="New sale" subtitle="Stock is deducted when items are released, regardless of payment status."
        :breadcrumbs="['Sales' => null, 'New sale' => null]" />

    <form method="POST" action="{{ route('sales.store') }}">
        @csrf
        <div class="row g-3">
            <div class="col-lg-5">
                <x-card title="Products" flush>
                    <div class="p-3 border-bottom">
                        <input type="search" class="form-control" placeholder="Search name, SKU or part number" data-pos-search aria-label="Search products">
                    </div>
                    <div class="list-group list-group-flush ona-pos-products">
                        @foreach ($products as $product)
                            <button type="button" class="list-group-item list-group-item-action ona-pos-product d-flex justify-content-between align-items-center"
                                data-pos-product data-id="{{ $product->id }}" data-name="{{ $product->name }}"
                                data-price="{{ $product->price }}" data-stock="{{ $product->stock }}"
                                data-search="{{ strtolower($product->name.' '.$product->sku.' '.$product->part_number) }}">
                                <span>
                                    <span class="d-block fw-semibold">{{ $product->name }}</span>
                                    <span class="small text-secondary">{{ $product->sku }} · Stock: {{ $product->stock }}</span>
                                </span>
                                <span class="ona-tabular">@money($product->price)</span>
                            </button>
                        @endforeach
                    </div>
                </x-card>
            </div>

            <div class="col-lg-7">
                <x-card title="Cart" flush class="mb-3">
                    <div class="table-responsive">
                        <table class="table ona-table">
                            <thead><tr><th>Item</th><th>Qty</th><th class="ona-num">Price</th><th class="ona-num">Total</th><th></th></tr></thead>
                            <tbody data-pos-cart></tbody>
                        </table>
                    </div>
                    <div data-pos-empty><x-empty-state icon="cart" title="Cart is empty">Select products on the left to add them.</x-empty-state></div>
                    <div data-pos-inputs></div>
                </x-card>

                <x-card>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label d-block">Payment type</label>
                            @foreach ($paymentTypes as $type)
                                <div class="form-check form-check-inline">
                                    <input class="form-check-input" type="radio" name="payment_type" id="payment-{{ $type->value }}" value="{{ $type->value }}" @checked($loop->first)>
                                    <label class="form-check-label" for="payment-{{ $type->value }}">{{ $type->label() }}</label>
                                </div>
                            @endforeach
                            <div class="mt-3">
                                <label for="customer_id" class="form-label">Customer</label>
                                <select id="customer_id" name="customer_id" class="form-select" data-pos-customer>
                                    <option value="">Walk-in customer</option>
                                    @foreach ($customers as $customer)
                                        <option value="{{ $customer->id }}" @disabled($customer->credit_restricted)>
                                            {{ $customer->name }}{{ $customer->credit_restricted ? ' (overdue, restricted)' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                <div class="form-text">Credit sales are for owner-approved trusted customers.</div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <dl class="row mb-2">
                                <dt class="col-6 fw-normal text-secondary">Subtotal</dt><dd class="col-6 text-end ona-tabular mb-1" data-pos-subtotal>₱0.00</dd>
                                <dt class="col-6 fw-normal text-secondary"><label for="discount">Discount</label></dt>
                                <dd class="col-6 mb-1"><input id="discount" type="number" name="discount" min="0" step="0.01" value="0" class="form-control form-control-sm text-end" data-pos-discount></dd>
                            </dl>
                            <div class="d-flex justify-content-between align-items-baseline border-top pt-2">
                                <span class="fw-semibold">Total</span>
                                <span class="ona-pos-total" data-pos-total>₱0.00</span>
                            </div>
                            <button class="btn btn-primary w-100 mt-3 py-2"><i class="bi bi-check2-circle me-1"></i>Complete sale</button>
                        </div>
                    </div>
                </x-card>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    @vite('resources/js/pages/sales-pos.js')
@endpush
