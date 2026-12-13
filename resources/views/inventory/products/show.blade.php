@extends('layouts.app')

@section('title', $product->name)

@section('content')
    <x-page-header :title="$product->name" :subtitle="$product->sku.' · '.$product->brand"
        :breadcrumbs="['Inventory' => null, 'Products' => route('inventory.products.index'), $product->name => null]">
        <a href="{{ route('inventory.products.index') }}" class="btn btn-outline-secondary">Back to products</a>
        @canopen('inventory.products.edit')
        <a href="{{ route('inventory.products.edit', $product->id) }}" class="btn btn-primary"><i class="bi bi-pencil"></i> Edit product</a>
        @endcanopen
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="On hand" :value="$product->stock.' '.$product->unit" icon="box-seam" :variant="$product->status->color()"
                :hint="collect([$product->status->label(), \App\Services\Inventory\ProductService::inPacks($product, $product->stock)])->filter()->join(' · ')" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Selling price" :value="\App\Support\Format::money($product->price)" icon="tag" variant="primary" :hint="'Per '.$product->unit.(auth()->user()->can('inventory_costs') ? ' · cost + '.$product->markup.'%' : '')" />
        </div>
        @can('inventory_costs')
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Cost" :value="\App\Support\Format::money($product->cost)" icon="receipt" variant="secondary" :hint="'Margin '.\App\Support\Format::money($product->price - $product->cost)" />
        </div>
        @endcan
        @can('inventory_costs')
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Stock value" :value="\App\Support\Format::money($product->stock * $product->cost)" icon="cash-stack" variant="success" hint="At cost" />
        </div>
        @endcan
    </div>

    <div class="row g-3">
        <div class="col-lg-4">
            <x-card title="Details" class="h-100">
                <dl class="row mb-0">
                    <dt class="col-5 text-secondary fw-normal">SKU</dt><dd class="col-7">{{ $product->sku }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Category</dt><dd class="col-7">{{ $product->category }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Brand</dt><dd class="col-7">{{ $product->brand }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Unit</dt><dd class="col-7">{{ $product->unit }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Also comes in</dt>
                    <dd class="col-7">
                        @forelse ($product->conversions as $pack)
                            <div>1 {{ $pack->unit }} = {{ $pack->quantity }} {{ \Illuminate\Support\Str::plural($product->unit, $pack->quantity) }}</div>
                        @empty
                            <span class="text-secondary">No packs</span>
                        @endforelse
                    </dd>
                    <dt class="col-5 text-secondary fw-normal">Status</dt><dd class="col-7 mb-0"><x-status-badge :status="$product->status" /></dd>
                </dl>
            </x-card>
        </div>
        <div class="col-lg-8">
            <x-card title="Recent stock movements" flush class="h-100">
                <x-slot:actions><a href="{{ route('inventory.movements.index', ['q' => $product->sku]) }}" class="small">All movements</a></x-slot:actions>
                <x-data-table>
                    <x-slot:head><th>Date</th><th>Type</th><th>Source</th><th>Reference</th><th class="ona-num">Quantity</th></x-slot:head>
                    @forelse ($movements as $movement)
                        <tr>
                            <td>@date($movement->date, 'M d, Y g:i A')</td>
                            <td><x-status-badge :status="$movement->type" /></td>
                            <td>{{ $movement->source }}</td>
                            <td>{{ $movement->reference }}</td>
                            <td class="ona-num {{ $movement->quantity < 0 ? 'text-danger' : 'text-success' }}">{{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty-state title="No stock movements yet" /></td></tr>
                    @endforelse
                </x-data-table>
            </x-card>
        </div>
    </div>

    @can('inventory_costs')
    <x-card title="Supplier costs" flush class="mt-3">
        @canopen('suppliers.comparison.index')
        <x-slot:actions><a href="{{ route('suppliers.comparison.index', ['q' => $product->sku]) }}" class="small">Price comparison</a></x-slot:actions>
        @endcanopen
        <x-data-table>
            <x-slot:head>
                <th>Supplier</th>
                <th>Payment terms</th>
                <th class="ona-num">Unit cost</th>
                <th class="ona-num">vs lowest</th>
                <th>Last purchased</th>
            </x-slot:head>
            @forelse ($supplierCosts?->offers ?? [] as $offer)
                @include('suppliers._offer-row', ['offer' => $offer, 'single' => $supplierCosts->offers->count() === 1])
            @empty
                <tr>
                    <td colspan="5">
                        <x-empty-state icon="truck" title="No supplier sells this product yet">
                            Add it to a supplier from the supplier's page.
                        </x-empty-state>
                    </td>
                </tr>
            @endforelse
        </x-data-table>
    </x-card>
    @endcan

    @can('inventory_costs')
    <x-card title="Price history" flush class="mt-3">
        <x-data-table>
            <x-slot:head>
                <th>Effective from</th>
                <th>Change</th>
                <th class="ona-num">Cost</th>
                <th class="ona-num">Markup</th>
                <th class="ona-num">Selling price</th>
                <th>By</th>
            </x-slot:head>
            @foreach ($priceHistory as $entry)
                <tr @class(['fw-semibold' => $loop->first])>
                    <td>
                        @date($entry->date)
                        @if ($loop->first)<x-status-badge label="Current" variant="primary" class="ms-1" />@endif
                    </td>
                    <td>
                        {{ $entry->change }}
                        @if ($entry->note)<div class="small text-secondary fw-normal">{{ $entry->note }}</div>@endif
                    </td>
                    <td class="ona-num">@money($entry->cost)</td>
                    <td class="ona-num">{{ $entry->markup }}%</td>
                    <td class="ona-num">@money($entry->price)</td>
                    <td class="small fw-normal">{{ $entry->user }}</td>
                </tr>
            @endforeach
        </x-data-table>
        <x-slot:footer>
            <span class="small text-secondary">
                <i class="bi bi-info-circle"></i>
                A new cost or markup changes the selling price for future sales only. Items already sold keep the price and cost they were sold at.
            </span>
        </x-slot:footer>
    </x-card>
    @endcan
@endsection
