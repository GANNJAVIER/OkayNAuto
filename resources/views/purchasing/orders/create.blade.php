@extends('layouts.app')

@section('title', 'New purchase order')

@use('App\Enums\StockStatus')

@section('content')
    @include('partials.store-closed')
    <x-page-header :title="'New purchase order '.$number" subtitle="Order from one supplier: only the products it sells can be added. Costs start at its last cost or quote; change them if the supplier quotes differently."
        :breadcrumbs="['Purchasing' => null, 'Purchase orders' => route('purchasing.orders.index'), 'New' => null]" />

    <form method="POST" action="{{ route('purchasing.orders.store') }}" data-po-form data-po-supplier-costs="{{ json_encode($supplierCosts) }}" novalidate>
        @csrf
        <div class="row g-3">
            <div class="col-lg-8">
                <x-card title="Products" flush>
                    <div class="p-3 border-bottom d-flex flex-wrap gap-2 align-items-end">
                        <div class="flex-grow-1">
                            <label for="po-product" class="form-label small mb-1">Add a product</label>
                            <select id="po-product" class="form-select" data-po-product>
                                <option value="" data-po-placeholder>Choose a product…</option>
                                @foreach ($catalog as $product)
                                    <option value="{{ $product->id }}" data-name="{{ $product->name }}" data-sku="{{ $product->sku }}"
                                        data-unit="{{ $product->unit }}" data-cost="{{ $product->cost }}" data-stock="{{ $product->stock }}">
                                        {{ $product->name }} ({{ $product->sku }}) · {{ $product->stock }} in stock
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <button type="button" class="btn btn-outline-primary" data-po-add-selected><i class="bi bi-plus-lg"></i> Add</button>
                        <div class="w-100 small text-secondary" data-po-picker-note>Choose the supplier first: the list shows only the products it sells.</div>
                    </div>

                    @php($low = $catalog->filter(fn ($p) => StockStatus::isLow($p->stock, $p->low_stock_level)))
                    @if ($low->isNotEmpty())
                        <div class="px-3 py-2 border-bottom small d-flex flex-wrap gap-2 align-items-center">
                            <span class="text-secondary">Low stock:</span>
                            @foreach ($low as $product)
                                <button type="button" class="btn btn-sm btn-outline-warning" data-po-add="{{ $product->id }}">
                                    {{ $product->name }} <span class="badge text-bg-warning">{{ $product->stock }}</span>
                                </button>
                            @endforeach
                        </div>
                    @endif

                    @error('lines')<div class="alert alert-danger rounded-0 mb-0 small">{{ $message }}</div>@enderror

                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Product</th>
                                    <th class="ona-num" style="width: 7rem">Quantity</th>
                                    <th class="ona-num" style="width: 9rem">Unit cost</th>
                                    <th class="ona-num">Amount</th>
                                    <th style="width: 3rem"><span class="visually-hidden">Remove</span></th>
                                </tr>
                            </thead>
                            <tbody data-po-lines>
                                @foreach ($lines as $i => $line)
                                    <tr data-po-line data-product-id="{{ $line->product->id }}">
                                        <td>
                                            <input type="hidden" name="lines[{{ $i }}][product_id]" value="{{ $line->product->id }}">
                                            <div class="fw-semibold">{{ $line->product->name }}</div>
                                            <div class="small text-secondary">{{ $line->product->sku }} · {{ $line->product->stock }} {{ $line->product->unit }} in stock</div>
                                            <div class="small text-danger" data-po-not-sold hidden>This supplier doesn't sell it: remove it.</div>
                                        </td>
                                        <td><input type="number" name="lines[{{ $i }}][quantity]" value="{{ $line->quantity }}" min="1" step="1" data-po-qty
                                            @class(['form-control form-control-sm text-end', 'is-invalid' => $errors->has("lines.$i.quantity")]) aria-label="Quantity of {{ $line->product->name }}"></td>
                                        <td><input type="number" name="lines[{{ $i }}][unit_cost]" value="{{ $line->unit_cost }}" min="0.01" step="0.01" data-po-cost
                                            @class(['form-control form-control-sm text-end', 'is-invalid' => $errors->has("lines.$i.unit_cost")]) aria-label="Unit cost of {{ $line->product->name }}"></td>
                                        <td class="ona-num fw-semibold" data-po-line-total>@money((float) $line->quantity * (float) $line->unit_cost)</td>
                                        <td><button type="button" class="btn btn-sm btn-light" data-po-remove aria-label="Remove {{ $line->product->name }}"><i class="bi bi-x-lg"></i></button></td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr data-po-empty @if ($lines->isNotEmpty()) hidden @endif>
                                    <td colspan="5"><x-empty-state icon="cart" title="No products yet">Add products above, or tap a low-stock item.</x-empty-state></td>
                                </tr>
                                <tr class="fw-semibold">
                                    <td>Total</td>
                                    <td class="ona-num" data-po-qty-total>{{ $lines->sum('quantity') }}</td>
                                    <td></td>
                                    <td class="ona-num fs-5" data-po-total>@money($lines->sum(fn ($l) => (float) $l->quantity * (float) $l->unit_cost))</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <template data-po-row>
                        <tr data-po-line data-product-id="__ID__">
                            <td>
                                <input type="hidden" name="lines[__I__][product_id]" value="__ID__">
                                <div class="fw-semibold">__NAME__</div>
                                <div class="small text-secondary">__SKU__ · __STOCK__ __UNIT__ in stock</div>
                                <div class="small text-danger" data-po-not-sold hidden>This supplier doesn't sell it: remove it.</div>
                            </td>
                            <td><input type="number" name="lines[__I__][quantity]" value="1" min="1" step="1" data-po-qty class="form-control form-control-sm text-end" aria-label="Quantity of __NAME__"></td>
                            <td><input type="number" name="lines[__I__][unit_cost]" value="__COST__" min="0.01" step="0.01" data-po-cost class="form-control form-control-sm text-end" aria-label="Unit cost of __NAME__"></td>
                            <td class="ona-num fw-semibold" data-po-line-total></td>
                            <td><button type="button" class="btn btn-sm btn-light" data-po-remove aria-label="Remove __NAME__"><i class="bi bi-x-lg"></i></button></td>
                        </tr>
                    </template>
                </x-card>
            </div>

            <div class="col-lg-4">
                <x-card title="Order" class="mb-3">
                    <x-form.select name="supplier_id" label="Supplier" :options="$suppliers" :selected="$selectedSupplier"
                        placeholder="Choose a supplier…" required help="Inactive suppliers cannot be ordered from." />
                    <div class="mb-3">
                        <div class="form-label">Expected delivery</div>
                        <div class="fw-semibold">@date($expected, 'D, M d, Y')</div>
                        <div class="form-text">Set to one week after ordering.</div>
                    </div>
                    <x-form.textarea name="notes" label="Notes for the supplier" rows="2" maxlength="500" />
                </x-card>
                <div class="d-grid gap-2">
                    <button class="btn btn-primary btn-lg"><i class="bi bi-cart-check"></i> Save purchase order</button>
                    <a href="{{ route('purchasing.orders.index') }}" class="btn btn-light">Cancel</a>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    @vite('resources/js/pages/purchasing.js')
@endpush
