@extends('layouts.app')

@section('title', 'New physical count')

@section('content')
    <x-page-header title="New physical count" subtitle="Count what is on the shelf and enter it next to the recorded quantity"
        :breadcrumbs="['Inventory' => null, 'Stock movements' => route('inventory.movements.index'), 'Physical counts' => route('inventory.counts.index'), 'New count' => null]">
        <a href="{{ route('inventory.counts.index') }}" class="btn btn-outline-secondary">Cancel</a>
    </x-page-header>

    <x-card flush>
        <x-slot:actions>
            <x-filter-bar :search="false">
                <select name="category" class="form-select form-select-sm w-auto" aria-label="Category to count">
                    <option value="">All categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected(request('category') === $category)>{{ $category }}</option>
                    @endforeach
                </select>
            </x-filter-bar>
        </x-slot:actions>

        <form id="count-form" method="POST" action="{{ route('inventory.counts.store') }}">
            @csrf
            <input type="hidden" name="category" value="{{ request('category') }}">

            <x-data-table>
                <x-slot:head>
                    <th>SKU</th>
                    <th>Product</th>
                    <th>Category</th>
                    <th class="ona-num">Recorded</th>
                    <th class="ona-num" style="width: 160px">Counted</th>
                </x-slot:head>
                @forelse ($products as $product)
                    <tr>
                        <td class="text-secondary small">{{ $product->sku }}</td>
                        <td>{{ $product->name }}</td>
                        <td>{{ $product->category }}</td>
                        <td class="ona-num">{{ $product->stock }} <span class="small text-secondary">{{ $product->unit }}</span></td>
                        <td>
                            <input type="number" name="counted[{{ $product->id }}]" value="{{ old('counted.'.$product->id) }}"
                                min="0" step="1" @class(["form-control form-control-sm text-end", "is-invalid" => $errors->has("counted.".$product->id)])
                                aria-label="Counted quantity of {{ $product->name }}">
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            <x-empty-state icon="box-seam" title="No products in this category yet">
                                <a href="{{ route('inventory.counts.create') }}">Count all categories</a>
                            </x-empty-state>
                        </td>
                    </tr>
                @endforelse
            </x-data-table>
        </form>

        <x-slot:footer>
            <div class="row g-3 align-items-end">
                <div class="col-md-8">
                    <label for="notes" class="form-label small mb-1">Notes</label>
                    <input type="text" id="notes" name="notes" form="count-form" class="form-control form-control-sm" placeholder="Optional">
                </div>
                <div class="col-md-4 d-flex gap-2 justify-content-md-end">
                    <button type="submit" form="count-form" name="action" value="draft" class="btn btn-outline-secondary">Save as in progress</button>
                    <button type="submit" form="count-form" name="action" value="complete" class="btn btn-primary"
                        data-confirm="Finish this count? Every variance will be posted as a stock adjustment." data-confirm-title="Finish count?">Finish count</button>
                </div>
            </div>
        </x-slot:footer>
    </x-card>
@endsection
