{{--
    Product fields, shared by edit (and add, when it is built).
    Needs: $product (or null), $categories, $markupRates.
    The selling price is not typed in: it is cost + markup, previewed live by
    resources/js/pages/product-form.js and worked out again on the server.
--}}
<div class="row g-3">
    <div class="col-lg-7">
        <x-card title="Details" class="h-100">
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
                        list="unit-options" help="How it is sold: piece, set, bottle, gallon…" />
                    <datalist id="unit-options">
                        @foreach (['piece', 'set', 'pair', 'bottle', 'liter', 'gallon', 'box'] as $unit)
                            <option value="{{ $unit }}">
                        @endforeach
                    </datalist>
                </div>
                @if ($product)
                    <div class="col-sm-6">
                        <label class="form-label">On hand</label>
                        <input type="text" class="form-control" value="{{ $product->stock }} {{ $product->unit }}" disabled>
                        <div class="form-text">Changed through Stock movements or Physical counts.</div>
                    </div>
                @endif
            </div>
        </x-card>
    </div>

    {{-- owner only --}}
    <div class="col-lg-5">
        <x-card title="Pricing" class="h-100">
            <div data-price-form>
                <x-form.input name="cost" type="number" label="Cost" :value="$product?->cost" required min="0" step="0.01"
                    :prepend="config('okaynauto.currency.symbol')" data-price-cost />

                <x-form.select name="markup" label="Markup on cost" :options="$markupRates" :selected="$product?->markup"
                    placeholder="Select a markup…" required data-price-markup />

                <dl class="row mb-0 pt-2 border-top">
                    <dt class="col-6 text-secondary fw-normal">Selling price</dt>
                    <dd class="col-6 text-end fs-5 fw-semibold mb-1" data-price-output>
                        {{ $product ? \App\Support\Format::money($product->price) : '—' }}
                    </dd>
                    <dt class="col-6 text-secondary fw-normal">Profit per {{ $product?->unit ?? 'unit' }}</dt>
                    <dd class="col-6 text-end mb-0" data-profit-output>
                        {{ $product ? \App\Support\Format::money($product->price - $product->cost) : '—' }}
                    </dd>
                </dl>
                <div class="form-text mt-3">
                    <i class="bi bi-info-circle"></i>
                    The new price applies to future sales only. Items already sold keep the price and cost they were sold at.
                </div>
            </div>
        </x-card>
    </div>
</div>

@push('scripts')
    @vite('resources/js/pages/product-form.js')
@endpush
