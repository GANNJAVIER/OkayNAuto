@extends('layouts.app')

@section('title', 'Stock movements')

@section('content')
    <x-page-header title="Stock movements" subtitle="Stock-in, stock-out, adjustments and returns."
        :breadcrumbs="['Inventory' => null, 'Stock movements' => null]">
        <button class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#adjust-stock"><i class="bi bi-sliders me-1"></i>Adjust stock</button>
    </x-page-header>

    <x-card flush>
        <x-slot:actions>
            <x-filter-bar dates placeholder="Product or reference">
                <select name="type" class="form-select form-select-sm w-auto" aria-label="Movement type">
                    <option value="">All types</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}">{{ $type->label() }}</option>
                    @endforeach
                </select>
            </x-filter-bar>
        </x-slot:actions>

        <x-data-table>
            <x-slot:head><th>Date</th><th>Product</th><th>Type</th><th>Reference</th><th>User</th><th class="ona-num">Qty</th><th class="ona-num">Balance</th></x-slot:head>
            @foreach ($movements as $movement)
                <tr>
                    <td class="text-nowrap">@date($movement->date, 'M d, Y g:i A')</td>
                    <td>{{ $movement->product }}</td>
                    <td><x-status-badge :status="$movement->type" /></td>
                    <td>{{ $movement->reference }}</td>
                    <td>{{ $movement->user }}</td>
                    <td class="ona-num {{ $movement->quantity < 0 ? 'text-danger' : 'text-success' }}">{{ sprintf('%+d', $movement->quantity) }}</td>
                    <td class="ona-num">{{ $movement->balance }}</td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection

@push('modals')
    <form method="POST" action="{{ route('inventory.movements.store') }}">
        @csrf
        <x-modal id="adjust-stock" title="Stock adjustment">
            <x-form.select name="product_id" label="Product" placeholder="Select product" required :options="$products->pluck('name', 'id')->all()" />
            <x-form.input name="quantity" label="Quantity change" type="number" required help="Use a negative number to reduce stock." />
            <x-form.textarea name="reason" label="Reason" required />
            <p class="small text-secondary mb-0"><i class="bi bi-shield-check me-1"></i>Adjustments require owner approval and are recorded in the audit trail.</p>
            <x-slot:footer>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Submit adjustment</button>
            </x-slot:footer>
        </x-modal>
    </form>
@endpush
