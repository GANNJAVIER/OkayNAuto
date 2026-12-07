@extends('layouts.app')

@section('title', 'Products')

@section('content')
    <x-page-header title="Products" subtitle="Product records, stock on hand and selling prices."
        :breadcrumbs="['Inventory' => null, 'Products' => null]">
        <a href="{{ route('inventory.products.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add product</a>
    </x-page-header>

    <x-card flush>
        <x-slot:actions>
            <x-filter-bar placeholder="Name, SKU or part number">
                <select name="category" class="form-select form-select-sm w-auto" aria-label="Category">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected(request('category') == $category->id)>{{ $category->name }}</option>
                    @endforeach
                </select>
            </x-filter-bar>
        </x-slot:actions>

        <x-data-table>
            <x-slot:head>
                <th>SKU</th><th>Product</th><th>Category</th><th>Brand</th><th>Unit</th>
                <th class="ona-num">Cost</th><th class="ona-num">Price</th><th class="ona-num">Stock</th><th></th>
            </x-slot:head>
            @foreach ($products as $product)
                <tr>
                    <td class="text-secondary">{{ $product->sku }}</td>
                    <td>
                        <a href="{{ route('inventory.products.show', $product->id) }}" class="fw-semibold">{{ $product->name }}</a>
                        <div class="small text-secondary">{{ $product->part_number }}</div>
                    </td>
                    <td>{{ $product->category }}</td>
                    <td>{{ $product->brand }}</td>
                    <td>{{ $product->unit }}</td>
                    {{-- Cost is owner-only once roles are enforced --}}
                    <td class="ona-num">@money($product->cost)</td>
                    <td class="ona-num">@money($product->price)</td>
                    <td class="ona-num">
                        @if ($product->stock <= $lowStockThreshold)
                            <span class="badge text-bg-{{ $product->stock === 0 ? 'danger' : 'warning' }}">{{ $product->stock }}</span>
                        @else
                            {{ $product->stock }}
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('inventory.products.edit', $product->id) }}" class="btn btn-sm btn-light" aria-label="Edit"><i class="bi bi-pencil"></i></a>
                    </td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection
