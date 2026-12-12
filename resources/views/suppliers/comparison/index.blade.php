@extends('layouts.app')

@section('title', 'Price comparison')

@section('content')
    <x-page-header title="Price comparison" subtitle="Purchase cost of each product across suppliers, lowest first."
        :breadcrumbs="['Suppliers' => route('suppliers.index'), 'Price comparison' => null]">
        @include('partials.preview-states')
    </x-page-header>

    <div class="alert alert-info d-flex gap-2 small">
        <i class="bi bi-lightbulb"></i>
        <div>The lowest cost is not always the best buy: compare the <strong>payment terms</strong> too. A supplier with 30 or 60 days lets the store sell the stock before paying.</div>
    </div>

    @if ($loadError)
        @include('partials.load-error', ['what' => 'supplier prices'])
    @else
        <x-card flush>
            <div class="px-3 py-2 border-bottom d-print-none">
                <x-filter-bar placeholder="Product, SKU or supplier…">
                    <select name="category" class="form-select form-select-sm w-auto" aria-label="Category">
                        <option value="">All categories</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                    @if ($filtered)
                        <a href="{{ route('suppliers.comparison.index') }}" class="btn btn-sm btn-link">Clear</a>
                    @endif
                </x-filter-bar>
            </div>

            <x-data-table>
                <x-slot:head>
                    <th>Supplier</th>
                    <th>Terms</th>
                    <th class="ona-num">Cost</th>
                    <th class="ona-num">vs lowest</th>
                    <th>Last purchased</th>
                </x-slot:head>

                @forelse ($products as $product)
                    <tr class="table-light">
                        <td colspan="5">
                            <div class="d-flex flex-wrap justify-content-between gap-2">
                                <span>
                                    <span class="fw-semibold">{{ $product->name }}</span>
                                    <span class="small text-secondary ms-2">{{ $product->sku }} &middot; {{ $product->category }} &middot; per {{ $product->unit }}</span>
                                </span>
                                <span class="small text-secondary">
                                    @if ($product->offers->count() > 1)
                                        {{ $product->offers->count() }} suppliers &middot; range @money($product->lowest)–@money($product->highest)
                                    @else
                                        1 supplier only
                                    @endif
                                </span>
                            </div>
                        </td>
                    </tr>
                    @foreach ($product->offers as $offer)
                        @include('suppliers._offer-row', ['offer' => $offer, 'single' => $product->offers->count() === 1, 'indent' => true])
                    @endforeach
                @empty
                    <tr>
                        <td colspan="5">
                            @if ($filtered)
                                <x-empty-state icon="search" title="No products match your filters">
                                    <a href="{{ route('suppliers.comparison.index') }}">Clear the filters</a> to see every product.
                                </x-empty-state>
                            @else
                                <x-empty-state icon="arrow-left-right" title="Nothing to compare yet">
                                    Link products to suppliers on each supplier's page, with their purchase cost.
                                    <div class="mt-3"><a href="{{ route('suppliers.index') }}" class="btn btn-sm btn-outline-primary">Go to suppliers</a></div>
                                </x-empty-state>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </x-data-table>
        </x-card>
    @endif
@endsection
