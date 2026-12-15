@extends('layouts.app')

@section('title', 'New sale')

@use('App\Enums\StockStatus')

@php
    // What the page script needs: products, trusted customers and, after a
    // failed submit, the cart that was sent.
    $productData = $products->map(fn ($p) => ['id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'unit' => $p->unit, 'price' => $p->price, 'stock' => $p->stock])->values();
    $customerData = $customers->map(fn ($c) => [
        'id' => $c->id, 'name' => $c->name, 'hold' => $c->credit_hold,
        'balance' => $c->balance, 'overdue' => $c->overdue, 'advance' => $c->advance,
        'url' => \App\Support\Access::route('billing.customers.show') ? route('billing.customers.show', $c->id) : null,
    ])->values();
    $initialCart = collect(old('items', []))->map(fn ($i) => ['id' => (int) ($i['product_id'] ?? 0), 'qty' => (int) ($i['quantity'] ?? 1)])->values();
    $type = old('payment_type', 'cash');
@endphp

@section('content')
    @include('partials.store-closed')
    <x-page-header title="New sale" :subtitle="'Receipt '.$number.' · '.$currentUser->name"
        :breadcrumbs="['Sales' => route('sales.index'), 'New sale' => null]">
        <a href="{{ route('sales.index') }}" class="btn btn-outline-secondary">Sales history</a>
    </x-page-header>

    <form method="POST" action="{{ route('sales.store') }}" class="ona-pos" data-pos
        data-pos-products="{{ $productData->toJson() }}" data-pos-customers="{{ $customerData->toJson() }}" data-pos-initial="{{ $initialCart->toJson() }}">
        @csrf

        <div class="row g-3">
            {{-- Products and cart --}}
            <div class="col-xl-7">
                <x-card title="Products" flush class="mb-3">
                    <div class="px-3 py-2 border-bottom">
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-upc-scan"></i></span>
                            <input type="search" class="form-control" placeholder="Search by name, brand or SKU, or scan a barcode…"
                                aria-label="Search products" autocomplete="off" autofocus data-pos-search>
                        </div>
                        <div class="form-text">Press Enter to add the first match. Out-of-stock items can still be sold: they are recorded as pending.</div>
                    </div>
                    <div class="ona-pos__products">
                        <x-data-table class="table-sm mb-0">
                            <x-slot:head>
                                <th>Product</th>
                                <th class="ona-num">Price</th>
                                <th class="ona-num">On hand</th>
                                <th class="text-end"><span class="visually-hidden">Add</span></th>
                            </x-slot:head>
                            @foreach ($products as $product)
                                <tr data-pos-product="{{ $product->id }}" data-pos-search-text="{{ mb_strtolower("{$product->name} {$product->brand} {$product->sku} {$product->category}") }}">
                                    <td>
                                        <div class="fw-semibold">{{ $product->name }}</div>
                                        <div class="small text-secondary">{{ $product->sku }} · {{ $product->brand }}</div>
                                    </td>
                                    <td class="ona-num">@money($product->price)<div class="small text-secondary">per {{ $product->unit }}</div></td>
                                    <td class="ona-num">
                                        {{ $product->stock }}
                                        @if ($product->status !== StockStatus::InStock)<div><x-status-badge :status="$product->status" /></div>@endif
                                    </td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-pos-add="{{ $product->id }}" aria-label="Add {{ $product->name }}">
                                            <i class="bi bi-plus-lg"></i> Add
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                            <tr data-pos-no-match hidden><td colspan="4" class="text-center text-secondary py-4">No product matches your search.</td></tr>
                        </x-data-table>
                    </div>
                </x-card>

                <x-card title="Cart" flush>
                    @error('items')<div class="alert alert-danger rounded-0 mb-0 small">{{ $message }}</div>@enderror
                    @if ($errors->has('items.*'))<div class="alert alert-danger rounded-0 mb-0 small">{{ $errors->first('items.*') }}</div>@endif
                    <div class="table-responsive">
                        <table class="table ona-table mb-0">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th class="ona-num">Price</th>
                                    <th class="ona-num" style="width: 8rem">Qty</th>
                                    <th class="ona-num">Amount</th>
                                    <th class="text-end"><span class="visually-hidden">Remove</span></th>
                                </tr>
                            </thead>
                            <tbody data-pos-cart></tbody>
                            <tbody data-pos-empty>
                                <tr>
                                    <td colspan="5">
                                        <x-empty-state icon="cart" title="The cart is empty">Search for a product above and add it.</x-empty-state>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </x-card>

                <template data-pos-row-template>
                    <tr data-pos-row>
                        <td>
                            <input type="hidden" data-pos-field="product_id">
                            <div class="fw-semibold" data-pos-field="name"></div>
                            <div class="small text-secondary" data-pos-field="sku"></div>
                            <div class="small text-warning-emphasis" data-pos-field="pending" hidden></div>
                        </td>
                        <td class="ona-num" data-pos-field="price"></td>
                        <td class="ona-num">
                            <input type="number" class="form-control form-control-sm text-end" min="1" max="999" step="1" data-pos-field="quantity" aria-label="Quantity">
                        </td>
                        <td class="ona-num fw-semibold" data-pos-field="amount"></td>
                        <td class="text-end">
                            <button type="button" class="btn btn-sm btn-light text-danger" data-pos-remove aria-label="Remove"><i class="bi bi-trash"></i></button>
                        </td>
                    </tr>
                </template>
            </div>

            {{-- Customer, payment and totals --}}
            <div class="col-xl-5">
                <div class="ona-pos__summary">
                    <x-card title="Customer and payment" class="mb-3">
                        <div class="mb-3">
                            <span class="form-label d-block">Payment<span class="text-danger">*</span></span>
                            <div class="btn-group w-100 ona-segmented" role="group" aria-label="Payment type">
                                <input type="radio" class="btn-check" name="payment_type" id="type-cash" value="cash" @checked($type === 'cash') data-pos-type>
                                <label class="btn" for="type-cash"><i class="bi bi-cash"></i> Cash</label>
                                <input type="radio" class="btn-check" name="payment_type" id="type-credit" value="credit" @checked($type === 'credit') data-pos-type>
                                <label class="btn" for="type-credit"><i class="bi bi-journal-text"></i> Credit (charge to account)</label>
                            </div>
                            @error('payment_type')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
                        </div>

                        <div class="mb-2">
                            <label for="customer_id" class="form-label">Customer</label>
                            <select id="customer_id" name="customer_id" @class(['form-select', 'is-invalid' => $errors->has('customer_id')]) data-pos-customer>
                                <option value="">Walk-in customer</option>
                                @foreach ($customers as $customer)
                                    <option value="{{ $customer->id }}" @selected((string) old('customer_id') === (string) $customer->id)>
                                        {{ $customer->name }}{{ $customer->credit_hold ? ' (credit hold)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('customer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            <div class="form-text">Credit is only for trusted customers approved by the owner.</div>
                        </div>
                        <div data-pos-customer-info></div>
                    </x-card>

                    <x-card title="Total">
                        <dl class="ona-pos__totals mb-3">
                            <dt>Subtotal</dt><dd data-pos-total="subtotal">@money(0)</dd>
                            <dt>Discount</dt><dd data-pos-total="discount">@money(0)</dd>
                            <dt class="ona-pos__grand">Total</dt><dd class="ona-pos__grand" data-pos-total="total">@money(0)</dd>
                        </dl>

                        {{-- Discounts: only for roles with "Give discounts" (Roles & Permissions). --}}
                        @can('sales_discount')
                        <details class="mb-3" @if (old('discount')) open @endif data-pos-discount-box>
                            <summary class="small fw-semibold text-primary">Give a discount{{ $currentUser->needsApproval('sales_discount') ? ' (owner approval)' : '' }}</summary>
                            <div class="row g-2 mt-1">
                                <div class="col-sm-5">
                                    <x-form.input name="discount" label="Amount" type="number" min="0" step="0.01" :prepend="config('okaynauto.currency.symbol')" data-pos-discount />
                                </div>
                                <div class="col-sm-7">
                                    <x-form.input name="discount_reason" label="Reason" maxlength="120" placeholder="e.g. Fleet order" data-pos-discount-reason />
                                </div>
                            </div>
                            <div class="form-text mt-n2">{{ $currentUser->needsApproval('sales_discount') ? 'A discount needs the owner\'s approval.' : 'Give the reason.' }} It is kept in the audit trail.</div>
                            @if ($currentUser->needsApproval('sales_discount'))
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" id="owner_approved" name="owner_approved" value="1" @checked(old('owner_approved'))>
                                    <label class="form-check-label small" for="owner_approved">The owner approved this discount</label>
                                </div>
                            @endif
                        </details>
                        @else
                            <input type="hidden" name="discount" value="" data-pos-discount>
                            <input type="hidden" name="discount_reason" value="" data-pos-discount-reason>
                        @endcan

                        <div data-pos-cash-box>
                            <x-form.input name="tendered" label="Amount received" type="number" min="0" step="0.01" :prepend="config('okaynauto.currency.symbol')" data-pos-tendered />
                            <div class="d-flex flex-wrap gap-1 mb-3" data-pos-quick-cash>
                                <button type="button" class="btn btn-sm btn-light" data-pos-cash="exact">Exact</button>
                                @foreach ([100, 500, 1000] as $note)
                                    <button type="button" class="btn btn-sm btn-light" data-pos-cash="{{ $note }}">+@money($note)</button>
                                @endforeach
                            </div>
                            <dl class="ona-pos__totals mb-3">
                                <dt>Change</dt><dd class="fs-5 fw-bold text-success" data-pos-total="change">@money(0)</dd>
                            </dl>
                        </div>

                        <div class="alert alert-warning small py-2" data-pos-pending-note hidden>
                            <i class="bi bi-hourglass-split"></i> <span></span>
                        </div>
                        <div class="alert alert-danger small py-2" data-pos-block hidden></div>

                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary btn-lg" data-pos-submit><i class="bi bi-check2-circle"></i> Complete sale</button>
                            <button type="button" class="btn btn-link btn-sm text-secondary" data-pos-clear>Clear the cart</button>
                        </div>
                    </x-card>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    @vite('resources/js/pages/sales-pos.js')
@endpush
