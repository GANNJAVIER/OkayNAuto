@extends('layouts.app')

@section('title', 'New physical count')

@section('content')
    <x-page-header title="New physical count" subtitle="Enter the counted quantity for each product. Variances are submitted for owner approval."
        :breadcrumbs="['Inventory' => null, 'Physical counts' => route('inventory.counts.index'), 'New' => null]" />

    <form method="POST" action="{{ route('inventory.counts.store') }}">
        @csrf
        <x-card flush>
            <x-slot:actions>
                <select name="scope" class="form-select form-select-sm w-auto" aria-label="Count scope">
                    <option>Fast-moving items (weekly)</option>
                    <option>All stock (monthly)</option>
                </select>
            </x-slot:actions>
            <x-data-table>
                <x-slot:head><th>Product</th><th class="ona-num">Recorded</th><th style="width: 160px">Counted</th><th>Remarks</th></x-slot:head>
                @foreach ($products as $i => $product)
                    <tr>
                        <td>{{ $product->name }}<div class="small text-secondary">{{ $product->sku }}</div></td>
                        <td class="ona-num">{{ $product->stock }}</td>
                        <td>
                            <input type="hidden" name="items[{{ $i }}][product_id]" value="{{ $product->id }}">
                            <input type="number" min="0" name="items[{{ $i }}][counted]" class="form-control form-control-sm" aria-label="Counted quantity for {{ $product->name }}">
                        </td>
                        <td><input type="text" name="items[{{ $i }}][remarks]" class="form-control form-control-sm" aria-label="Remarks"></td>
                    </tr>
                @endforeach
            </x-data-table>
            <x-slot:footer>
                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('inventory.counts.index') }}" class="btn btn-light">Cancel</a>
                    <button class="btn btn-primary">Submit count</button>
                </div>
            </x-slot:footer>
        </x-card>
    </form>
@endsection
