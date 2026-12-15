@extends('layouts.app')

@section('title', 'Physical counts')

@section('content')
    <x-page-header title="Physical counts" subtitle="Shelf counts compared with the quantity the system records"
        :breadcrumbs="['Inventory' => null, 'Stock movements' => route('inventory.movements.index'), 'Physical counts' => null]">
        @canopen('inventory.counts.create')
        <a href="{{ route('inventory.counts.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> New count</a>
        @endcanopen
    </x-page-header>

    @include('inventory._stock-tabs')

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Last completed count" :value="\App\Support\Format::date($summary['last_date'])" icon="calendar-check" variant="primary" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="In progress" :value="$summary['in_progress']" icon="hourglass-split" variant="warning" hint="Counts not finished yet" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Items with variance" :value="$summary['last_variance_items']" icon="exclamation-diamond" variant="danger" hint="In the last completed count" />
        </div>
        @can('inventory_costs')
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Net variance value" :value="\App\Support\Format::money($summary['last_variance_value'])" icon="cash-stack" variant="secondary" hint="At cost, last completed count" />
        </div>
        @endcan
    </div>

    <x-card flush>
        <x-data-table>
            <x-slot:head>
                <th>Reference</th>
                <th>Date</th>
                <th>Scope</th>
                <th>Counted by</th>
                <th class="ona-num">Items</th>
                <th class="ona-num">With variance</th>
                @can('inventory_costs')<th class="ona-num">Variance value</th>@endcan
                <th>Status</th>
            </x-slot:head>
            @forelse ($counts as $count)
                <tr>
                    <td><a href="{{ route('inventory.counts.show', $count->id) }}">{{ $count->reference }}</a></td>
                    <td>@date($count->date)</td>
                    <td>{{ $count->scope }}</td>
                    <td>{{ $count->counted_by }}</td>
                    <td class="ona-num">{{ $count->counted_items }} / {{ $count->items }}</td>
                    <td class="ona-num">{{ $count->variance_items }}</td>
                    @can('inventory_costs')<td class="ona-num {{ $count->variance_value < 0 ? 'text-danger' : '' }}">@money($count->variance_value)</td>@endcan
                    <td><x-status-badge :status="$count->status" /></td>
                </tr>
            @empty
                <tr>
                    <td colspan="8">
                        <x-empty-state icon="clipboard-check" title="No physical counts yet">
                            @canopen('inventory.counts.create')
                            <a href="{{ route('inventory.counts.create') }}">Start the first count</a>
                            @endcanopen
                        </x-empty-state>
                    </td>
                </tr>
            @endforelse
        </x-data-table>
        <x-pagination :items="$counts" noun="physical count" />
    </x-card>
@endsection
