@extends('layouts.app')

@section('title', $count->reference)

@section('content')
    <x-page-header :title="'Physical count '.$count->reference"
        :subtitle="\App\Support\Format::date($count->date).' · '.$count->scope.' · Counted by '.$count->counted_by"
        :breadcrumbs="['Inventory' => null, 'Stock movements' => route('inventory.movements.index'), 'Physical counts' => route('inventory.counts.index'), $count->reference => null]">
        <a href="{{ route('inventory.counts.index') }}" class="btn btn-outline-secondary">Back to counts</a>
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Status" :value="$count->status->label()" icon="clipboard-check" :variant="$count->status->color()" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Items counted" :value="$count->counted_items.' of '.$count->items" icon="list-check" variant="primary" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="With variance" :value="$count->variance_items" icon="exclamation-diamond" variant="danger" hint="Counted differs from recorded" />
        </div>
        @can('inventory_costs')
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Net variance value" :value="\App\Support\Format::money($count->variance_value)" icon="cash-stack" variant="secondary" hint="At cost" />
        </div>
        @endcan
    </div>

    @if ($count->status === \App\Enums\CountStatus::Completed && $count->variance_items)
        <div class="alert alert-info d-flex align-items-center gap-2">
            <i class="bi bi-info-circle"></i>
            <div>Variances were posted as adjustments under reference {{ $count->reference }}.
                <a href="{{ route('inventory.movements.index', ['q' => $count->reference]) }}">See the movements</a></div>
        </div>
    @endif

    <x-card title="Count sheet" flush>
        <x-data-table>
            <x-slot:head>
                <th>SKU</th>
                <th>Product</th>
                <th class="ona-num">Recorded</th>
                <th class="ona-num">Counted</th>
                <th class="ona-num">Variance</th>
                @can('inventory_costs')<th class="ona-num">Variance value</th>@endcan
                <th class="text-end d-print-none"><span class="visually-hidden">Open</span></th>
            </x-slot:head>
            @foreach ($count->lines as $line)
                <tr>
                    <td class="text-secondary small">{{ $line->sku }}</td>
                    <td class="fw-semibold">{{ $line->product }}</td>
                    <td class="ona-num">{{ $line->recorded }} <span class="small text-secondary">{{ $line->unit }}</span></td>
                    <td class="ona-num">
                        @if ($line->counted === null)
                            <span class="text-secondary small">Not counted</span>
                        @else
                            {{ $line->counted }} <span class="small text-secondary">{{ $line->unit }}</span>
                        @endif
                    </td>
                    <td @class(['ona-num', 'text-danger' => $line->variance < 0, 'text-success' => $line->variance > 0, 'text-secondary' => ! $line->variance])>
                        @if ($line->variance === null)
                            —
                        @else
                            {{ $line->variance > 0 ? '+' : '' }}{{ $line->variance }}
                        @endif
                    </td>
                    @can('inventory_costs')<td class="ona-num">@money($line->variance_value)</td>@endcan
                    <td class="text-end d-print-none"><a href="{{ route('inventory.products.show', $line->product_id) }}" class="btn btn-sm btn-outline-secondary text-nowrap">View product</a></td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>

    @if ($count->notes)
        <p class="text-secondary small mt-3 mb-0">Notes: {{ $count->notes }}</p>
    @endif
@endsection
