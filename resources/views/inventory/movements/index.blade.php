@extends('layouts.app')

@section('title', 'Stock movements')

@section('content')
    <x-page-header title="Stock movements" subtitle="Every stock-in, stock-out and adjustment, newest first"
        :breadcrumbs="['Inventory' => null, 'Stock movements' => null]">
        @canopen('inventory.counts.create')
        <a href="{{ route('inventory.counts.create') }}" class="btn btn-outline-secondary"><i class="bi bi-clipboard-check"></i> New physical count</a>
        @endcanopen
        @canopen('inventory.movements.store')
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#record-movement">
            <i class="bi bi-plus-lg"></i> Record adjustment
        </button>
        @endcanopen
    </x-page-header>

    @include('inventory._stock-tabs')

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Stock in" :value="number_format($summary['in']).' units'" icon="box-arrow-in-down" variant="success" hint="Matching the filters" />
        </div>
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Stock out" :value="number_format($summary['out']).' units'" icon="box-arrow-up" variant="danger" hint="Matching the filters" />
        </div>
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Adjustments" :value="$summary['adjustments']" icon="sliders" variant="secondary" hint="Corrections, damage and count variances" />
        </div>
    </div>

    <x-card flush>
        <x-slot:actions>
            <x-filter-bar dates placeholder="Search product, SKU or reference…">
                <select name="type" class="form-select form-select-sm w-auto" aria-label="Movement type">
                    <option value="">All types</option>
                    @foreach (\App\Enums\MovementType::cases() as $type)
                        <option value="{{ $type->value }}" @selected(request('type') === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
            </x-filter-bar>
        </x-slot:actions>

        <x-data-table>
            <x-slot:head>
                <th>Date</th>
                <th>Product</th>
                <th>Type</th>
                <th>Source</th>
                <th>Reference</th>
                <th class="ona-num">Quantity</th>
                <th>By</th>
                <th class="text-end d-print-none"><span class="visually-hidden">Open</span></th>
            </x-slot:head>
            @forelse ($movements as $movement)
                <tr>
                    <td class="text-nowrap">@date($movement->date, 'M d, Y g:i A')</td>
                    <td>
                        <span class="fw-semibold">{{ $movement->product }}</span>
                        <div class="small text-secondary">{{ $movement->sku }}</div>
                    </td>
                    <td><x-status-badge :status="$movement->type" /></td>
                    <td>
                        {{ $movement->source }}
                        @if ($movement->notes)<div class="small text-secondary">{{ $movement->notes }}</div>@endif
                    </td>
                    <td>{{ $movement->reference }}</td>
                    <td class="ona-num {{ $movement->quantity < 0 ? 'text-danger' : 'text-success' }}">
                        {{ $movement->quantity > 0 ? '+' : '' }}{{ $movement->quantity }}
                        <span class="small text-secondary">{{ $movement->unit }}</span>
                    </td>
                    <td class="small">{{ $movement->user }}</td>
                    <td class="text-end d-print-none"><a href="{{ route('inventory.products.show', $movement->product_id) }}" class="btn btn-sm btn-outline-secondary text-nowrap">View product</a></td>
                </tr>
            @empty
                <tr>
                    <td colspan="8">
                        <x-empty-state icon="search" title="No stock movements match your filters">
                            <a href="{{ route('inventory.movements.index') }}">Clear filters</a>
                        </x-empty-state>
                    </td>
                </tr>
            @endforelse
        </x-data-table>
        <x-pagination :items="$movements" noun="movement" />
    </x-card>
@endsection

@push('modals')
    <x-modal id="record-movement" title="Record adjustment {{ $nextAdjustment }}">
        <p class="small text-secondary">
            Deliveries, sales and returns record their own movements in Purchasing and Sales. Use an adjustment only for
            stock that changes any other way, such as damaged, lost or found items.
        </p>
        <form id="record-movement-form" method="POST" action="{{ route('inventory.movements.store') }}">
            @csrf
            <input type="hidden" name="_modal" value="record-movement">
            <x-form.select name="product_id" label="Product" :options="$products" placeholder="Select a product…" required />
            <x-form.input name="quantity" type="number" label="Quantity" required step="1"
                help="Positive to add stock (found), negative to remove it (damaged or lost)." />
            <x-form.textarea name="notes" label="Reason" required rows="2" placeholder="Why the stock changed" />
        </form>
        <x-slot:footer>
            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="record-movement-form" class="btn btn-primary">Save adjustment</button>
        </x-slot:footer>
    </x-modal>
    <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
@endpush
