@extends('layouts.app')

@section('title', 'Products')

@section('content')
    <x-page-header title="Products" subtitle="Every item the store carries and how much is on hand"
        :breadcrumbs="['Inventory' => null, 'Products' => null]">
        <a href="{{ route('inventory.products.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Add product</a>
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Products" :value="$summary['total']" icon="box-seam" variant="primary" hint="Items in the catalog" />
        </div>
        {{-- owner only --}}
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Stock value" :value="\App\Support\Format::money($summary['stock_value'])" icon="cash-stack" variant="success" hint="At cost" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Low stock" :value="$summary['low']" icon="exclamation-triangle" variant="warning" :hint="config('okaynauto.low_stock_level').' or fewer on hand'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Out of stock" :value="$summary['out']" icon="x-octagon" variant="danger" hint="Nothing on hand" />
        </div>
    </div>

    <x-card flush>
        <x-slot:actions>
            <x-filter-bar placeholder="Search name, SKU or brand…">
                <select name="category" class="form-select form-select-sm w-auto" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
                <select name="status" class="form-select form-select-sm w-auto" aria-label="Stock status">
                    <option value="">All stock levels</option>
                    @foreach (\App\Enums\StockStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-filter-bar>
        </x-slot:actions>

        <x-data-table>
            <x-slot:head>
                <th>SKU</th>
                <th>Product</th>
                <th>Category</th>
                <th class="ona-num">Cost</th>{{-- owner only --}}
                <th class="ona-num">Price</th>
                <th class="ona-num">On hand</th>
                <th>Status</th>
            </x-slot:head>
            @forelse ($products as $product)
                <tr>
                    <td class="text-secondary small">{{ $product->sku }}</td>
                    <td>
                        <a href="{{ route('inventory.products.show', $product->id) }}">{{ $product->name }}</a>
                        <div class="small text-secondary">{{ $product->brand }}</div>
                    </td>
                    <td>{{ $product->category }}</td>
                    <td class="ona-num">@money($product->cost)</td>{{-- owner only --}}
                    <td class="ona-num">
                        @money($product->price)
                        <div class="small text-secondary">+{{ $product->markup }}%</div>{{-- owner only --}}
                    </td>
                    <td class="ona-num">{{ $product->stock }} <span class="small text-secondary">{{ $product->unit }}</span></td>
                    <td><x-status-badge :status="$product->status" /></td>
                </tr>
            @empty
                <tr>
                    <td colspan="7">
                        <x-empty-state icon="search" title="No products match your filters">
                            <a href="{{ route('inventory.products.index') }}">Clear filters</a>
                        </x-empty-state>
                    </td>
                </tr>
            @endforelse
        </x-data-table>
    </x-card>
@endsection
