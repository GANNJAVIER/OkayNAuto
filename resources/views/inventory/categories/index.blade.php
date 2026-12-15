@extends('layouts.app')

@section('title', 'Categories')

@section('content')
    <x-page-header title="Categories" subtitle="How products are grouped, and how much stock each group holds"
        :breadcrumbs="['Inventory' => null, 'Categories' => null]">
        @canopen('inventory.categories.store')
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#add-category">
            <i class="bi bi-plus-lg"></i> Add category
        </button>
        @endcanopen
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Categories" :value="$summary['total']" icon="tags" variant="primary" hint="In the catalog" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="In use" :value="$summary['in_use']" icon="box-seam" variant="success" hint="Have at least one product" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Empty" :value="$summary['empty']" icon="inbox" variant="secondary" hint="No products yet" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Need restocking" :value="$summary['needs_restock']" icon="exclamation-triangle" variant="warning" hint="Have low or out-of-stock items" />
        </div>
    </div>

    <x-card flush>
        <x-slot:actions>
            <x-filter-bar placeholder="Search categories…" />
        </x-slot:actions>

        <x-data-table>
            <x-slot:head>
                <th>Category</th>
                <th class="ona-num">Products</th>
                <th class="ona-num">On hand</th>
                @can('inventory_costs')<th class="ona-num">Stock value</th>@endcan
                <th>Restock</th>
                <th></th>
            </x-slot:head>
            @forelse ($categories as $category)
                <tr>
                    <td class="fw-semibold">{{ $category->name }}</td>
                    <td class="ona-num">{{ $category->products }}</td>
                    <td class="ona-num">{{ number_format($category->on_hand) }}</td>
                    @can('inventory_costs')<td class="ona-num">@money($category->stock_value)</td>@endcan
                    <td>
                        @if ($category->needs_restock)
                            <x-status-badge :label="$category->needs_restock.' '.Str::plural('item', $category->needs_restock)" variant="warning" />
                        @elseif ($category->products)
                            <span class="text-secondary small">Stock OK</span>
                        @else
                            <span class="text-secondary small">—</span>
                        @endif
                    </td>
                    <td class="text-end">
                        @if ($category->products)
                            <a href="{{ route('inventory.products.index', ['category' => $category->name]) }}" class="small">View products</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">
                        <x-empty-state icon="search" title="No categories match your search">
                            <a href="{{ route('inventory.categories.index') }}">Clear search</a>
                        </x-empty-state>
                    </td>
                </tr>
            @endforelse
        </x-data-table>
        <x-pagination :items="$categories" noun="category" />
    </x-card>
@endsection

@push('modals')
    <x-modal id="add-category" title="Add category">
        <form id="add-category-form" method="POST" action="{{ route('inventory.categories.store') }}">
            @csrf
            <input type="hidden" name="_modal" value="add-category">
            <x-form.input name="name" label="Category name" required maxlength="60" placeholder="For example: Clutch Kits" />
        </form>
        <x-slot:footer>
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="add-category-form" class="btn btn-primary">Save category</button>
        </x-slot:footer>
    </x-modal>
    <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
@endpush
