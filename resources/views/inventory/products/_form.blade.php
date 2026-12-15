{{--
    Product fields, shared by add and edit.
    Needs: $product (null when adding), $categories, $markupRates,
    $supplierOptions (id => name) and $productSuppliers (ids the product has).
    The selling price is not typed in: it is cost + markup, previewed live by
    resources/js/pages/product-form.js and worked out again on the server.
    Adding starts at config('okaynauto.default_markup') and asks for the stock
    on hand; after that, stock changes only through Stock movements or counts.
--}}
@php
    $conversionRows = collect(old('conversions', $product?->conversions?->map(fn ($c) => (array) $c)->all() ?? []))->values();
    $maxConversions = 3;
    // At least one row, so there is always a dropdown to pick from.
    $supplierRows = collect(old('suppliers', $productSuppliers))->values()->whenEmpty(fn ($rows) => $rows->push(null));
@endphp

<div class="row g-3">
    <div class="col-lg-7">
        <x-card title="Details" class="mb-3">
            <div class="row">
                <div class="col-sm-8">
                    <x-form.input name="name" label="Product name" :value="$product?->name" required maxlength="120" />
                </div>
                <div class="col-sm-4">
                    <x-form.input name="sku" label="SKU / part number" :value="$product?->sku" required maxlength="40" />
                </div>
                <div class="col-sm-6">
                    <x-form.select name="category" label="Category" :options="$categories" :selected="$product?->category"
                        placeholder="Select a category…" required />
                </div>
                <div class="col-sm-6">
                    <x-form.input name="brand" label="Brand" :value="$product?->brand" maxlength="60" />
                </div>
                <div class="col-sm-6">
                    <x-form.input name="unit" label="Unit" :value="$product?->unit" required maxlength="20"
                        list="unit-options" help="How it is sold: piece, set, bottle, gallon…" data-unit-base />
                    <datalist id="unit-options">
                        @foreach (\App\Services\Inventory\ProductService::UNITS as $unit)
                            <option value="{{ $unit }}">
                        @endforeach
                    </datalist>
                </div>
                <div class="col-sm-6">
                    @if ($product)
                        <label class="form-label" for="on-hand">On hand</label>
                        <input type="text" id="on-hand" class="form-control" value="{{ $product->stock }} {{ $product->unit }}" disabled>
                        <div class="form-text">Changed through Stock movements or Physical counts.</div>
                    @else
                        <x-form.input name="stock" type="number" label="Stock on hand" value="0" required min="0" step="1"
                            help="Count what is on the shelf now. Later changes go through Stock movements." />
                    @endif
                </div>
                <div class="col-sm-6">
                    {{-- FR-INV-10: each product's own reorder point; new products start at Settings > Inventory. --}}
                    <x-form.input name="low_stock_level" type="number" label="Low-stock level" required min="0" max="100000" step="1"
                        :value="$product?->low_stock_level ?? config('okaynauto.low_stock_level')"
                        help="Flagged as low stock at or below this many on hand." />
                </div>
            </div>
        </x-card>

        <x-card title="Unit conversions" data-conversions>
            <p class="small text-secondary">
                Packs the product also comes in, for counting deliveries and stock. Stock and prices stay in the product's own unit.
            </p>
            @error('conversions')<div class="alert alert-danger small py-2">{{ $message }}</div>@enderror
            @for ($i = 0; $i < $maxConversions; $i++)
                @php($row = $conversionRows[$i] ?? null)
                <div class="row g-2 align-items-start mb-2" data-conversion-row @if (! $row && $i > 0) hidden @endif>
                    <div class="col-auto pt-2">1</div>
                    <div class="col">
                        <input type="text" name="conversions[{{ $i }}][unit]" value="{{ $row['unit'] ?? '' }}" maxlength="20" list="unit-options"
                            placeholder="box" aria-label="Pack unit {{ $i + 1 }}"
                            @class(['form-control', 'is-invalid' => $errors->has("conversions.$i.unit")])>
                        @error("conversions.$i.unit")<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-auto pt-2">=</div>
                    <div class="col">
                        <input type="number" name="conversions[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? '' }}" min="2" step="1"
                            placeholder="12" aria-label="How many in pack {{ $i + 1 }}"
                            @class(['form-control text-end', 'is-invalid' => $errors->has("conversions.$i.quantity")])>
                        @error("conversions.$i.quantity")<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-3 pt-2 text-secondary" data-unit-label>{{ old('unit', $product?->unit) ?: 'unit' }}</div>
                    <div class="col-auto">
                        <button type="button" class="btn btn-light" data-conversion-remove aria-label="Remove this conversion">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                </div>
            @endfor
            <button type="button" class="btn btn-sm btn-outline-secondary" data-conversion-add>
                <i class="bi bi-plus-lg"></i> Add another
            </button>
        </x-card>
    </div>

    {{-- Cost and markup: this form is behind inventory_costs (owner only, routes/modules/inventory.php). --}}
    <div class="col-lg-5">
        <x-card title="Pricing" class="mb-3">
            <div data-price-form>
                <x-form.input name="cost" type="number" label="Cost" :value="$product?->cost" required min="0" step="0.01"
                    :prepend="config('okaynauto.currency.symbol')" data-price-cost />

                <x-form.select name="markup" label="Markup on cost" :options="$markupRates" :selected="$product?->markup ?? config('okaynauto.default_markup')"
                    placeholder="Select a markup…" required data-price-markup />

                <dl class="row mb-0 pt-2 border-top">
                    <dt class="col-6 text-secondary fw-normal">Selling price</dt>
                    <dd class="col-6 text-end fs-5 fw-semibold mb-1" data-price-output>
                        {{ $product ? \App\Support\Format::money($product->price) : '—' }}
                    </dd>
                    <dt class="col-6 text-secondary fw-normal">Profit per <span data-unit-label>{{ old('unit', $product?->unit) ?: 'unit' }}</span></dt>
                    <dd class="col-6 text-end mb-0" data-profit-output>
                        {{ $product ? \App\Support\Format::money($product->price - $product->cost) : '—' }}
                    </dd>
                </dl>
                <div class="form-text mt-3">
                    <i class="bi bi-info-circle"></i>
                    @if ($product)
                        The new price applies to future sales only. Items already sold keep the price and cost they were sold at.
                    @else
                        Use the cost on the supplier's latest invoice. Deliveries at a new cost update it later.
                    @endif
                </div>
            </div>
        </x-card>

        {{-- Who sells it: the product is listed on each supplier's page (no cost there: costs come from deliveries). --}}
        <x-card title="Suppliers" data-supplier-rows>
            <p class="small text-secondary">
                Suppliers that sell this product. It is added to each supplier's Products; compare their costs on this product's page.
            </p>
            @error('suppliers')<div class="alert alert-danger small py-2">{{ $message }}</div>@enderror
            <div data-supplier-list>
                @foreach ($supplierRows as $i => $supplierId)
                    @include('inventory.products._supplier-row', ['i' => $i, 'selected' => $supplierId])
                @endforeach
            </div>
            <template data-supplier-template>
                @include('inventory.products._supplier-row', ['i' => null, 'selected' => null])
            </template>
            @if ($supplierOptions)
                <button type="button" class="btn btn-sm btn-outline-secondary" data-supplier-add>
                    <i class="bi bi-plus-lg"></i> Add supplier
                </button>
            @else
                <p class="small mb-0">No active suppliers yet. <a href="{{ route('suppliers.create') }}">Add a supplier</a> first.</p>
            @endif
        </x-card>
    </div>
</div>

@push('scripts')
    @vite('resources/js/pages/product-form.js')
@endpush
