{{-- Shared by create and edit. $product is null when creating. --}}
@php($product ??= null)

<div class="row g-3">
    <div class="col-lg-8">
        <x-card title="Product details" class="mb-3">
            <div class="row">
                <div class="col-md-8"><x-form.input name="name" label="Product name" :value="$product?->name" required /></div>
                <div class="col-md-4"><x-form.input name="sku" label="SKU" :value="$product?->sku" /></div>
                <div class="col-md-6">
                    <x-form.select name="category_id" label="Category" placeholder="Select category" required
                        :options="$categories->pluck('name', 'id')->all()"
                        :selected="$categories->firstWhere('name', $product?->category)?->id" />
                </div>
                <div class="col-md-6"><x-form.input name="brand" label="Brand" :value="$product?->brand" /></div>
                <div class="col-md-6"><x-form.input name="part_number" label="Part number" :value="$product?->part_number" /></div>
                <div class="col-md-6">
                    <x-form.select name="unit" label="Base unit" required :options="array_combine($units, array_map('ucfirst', $units))" :selected="$product?->unit" />
                </div>
            </div>
        </x-card>

        <x-card title="Unit conversions">
            <p class="small text-secondary">Purchase and sell in different units, e.g. 1 box = 12 bottles.</p>
            <div class="row g-2 align-items-end">
                <div class="col-4"><x-form.select name="conversions[0][from_unit]" label="From unit" :options="array_combine($units, $units)" selected="box" /></div>
                <div class="col-4"><x-form.input name="conversions[0][quantity]" label="Equals" type="number" min="1" value="12" /></div>
                <div class="col-4"><p class="mb-3 pb-2 text-secondary">× base unit</p></div>
            </div>
        </x-card>
    </div>

    <div class="col-lg-4">
        <x-card title="Pricing" class="mb-3">
            <x-form.input name="cost" label="Cost" type="number" step="0.01" prepend="₱" :value="$product?->cost" />
            <x-form.input name="markup" label="Markup" type="number" step="0.01" prepend="%" help="Variable per product." />
            <x-form.input name="price" label="Selling price" type="number" step="0.01" prepend="₱" :value="$product?->price" required />
        </x-card>
        <x-card title="Stock">
            <x-form.input name="low_stock_threshold" label="Low-stock threshold" type="number" min="0"
                help="Pending client approval: no minimum levels are set yet." />
            @unless ($product)
                <x-form.input name="opening_stock" label="Opening stock" type="number" min="0" value="0" />
            @endunless
        </x-card>
    </div>
</div>
