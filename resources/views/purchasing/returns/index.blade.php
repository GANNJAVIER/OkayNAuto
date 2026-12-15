@extends('layouts.app')

@section('title', 'Supplier returns')

@use('App\Enums\SupplierReturnStatus')
@use('App\Support\Format')
@use('Illuminate\Support\Str')

@section('content')
    <x-page-header title="Supplier returns" subtitle="Stocked items sent back to the supplier because a fault was found after delivery."
        :breadcrumbs="['Purchasing' => null, 'Supplier returns' => null]">
        @include('partials.preview-states')
        @canopen('purchasing.returns.create')
        <a href="{{ route('purchasing.returns.create') }}" class="btn btn-primary"><i class="bi bi-arrow-return-left"></i> Return to supplier</a>
        @endcanopen
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Supplier returns" :value="$summary['count']" icon="arrow-return-left" variant="primary" :hint="Format::money($summary['value']).' at delivery cost'" />
        </div>
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Awaiting replacement" :value="$summary['awaiting']" icon="hourglass-split" variant="warning"
                :hint="$summary['awaiting_items'].' '.Str::plural('item', $summary['awaiting_items']).' owed by suppliers'" />
        </div>
        <div class="col-sm-12 col-xl-4">
            <div class="card h-100"><div class="card-body small text-secondary">
                Items refused when a delivery arrives are <strong>rejected</strong> on that delivery instead: they never enter stock and are not billed.
            </div></div>
        </div>
    </div>

    @if ($loadError)
        @include('partials.load-error', ['what' => 'supplier returns'])
    @else
        <x-card flush>
            <div class="px-3 py-2 border-bottom d-print-none">
                <x-filter-bar placeholder="SRN or DR no., supplier or product…">
                    <select name="status" class="form-select form-select-sm w-auto" aria-label="Status">
                        <option value="">Any status</option>
                        @foreach (SupplierReturnStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                    @if ($filtered)
                        <a href="{{ route('purchasing.returns.index') }}" class="btn btn-sm btn-link">Clear</a>
                    @endif
                </x-filter-bar>
            </div>
            <x-data-table>
                <x-slot:head>
                    <th>Return</th><th>Supplier</th><th>Items</th><th>Delivery</th><th class="ona-num">Value</th><th>Status</th>
                </x-slot:head>
                @forelse ($returns as $return)
                    <tr>
                        <td class="text-nowrap">
                            <a href="{{ route('purchasing.returns.show', $return->id) }}" class="fw-semibold">{{ $return->number }}</a>
                            <div class="small text-secondary">@date($return->date) · {{ $return->returned_by }}</div>
                        </td>
                        <td>{{ $return->supplier }}</td>
                        <td>
                            @foreach ($return->lines as $line)<div>{{ $line->quantity }} × {{ $line->name }}</div>@endforeach
                            <div class="small text-secondary">{{ $return->reason }}</div>
                        </td>
                        <td><a href="{{ route('purchasing.deliveries.show', $return->delivery_id) }}">{{ $return->delivery_number }}</a></td>
                        <td class="ona-num">@money($return->value)</td>
                        <td><x-status-badge :status="$return->status" /></td>
                    </tr>
                @empty
                    <tr><td colspan="6">
                        @if ($filtered)
                            <x-empty-state icon="search" title="No returns match your filters"><a href="{{ route('purchasing.returns.index') }}">Clear the filters</a>.</x-empty-state>
                        @else
                            <x-empty-state icon="arrow-return-left" title="No supplier returns">Nothing has been sent back to a supplier.</x-empty-state>
                        @endif
                    </td></tr>
                @endforelse
            </x-data-table>
            <x-pagination :items="$returns" noun="return" />
        </x-card>
    @endif
@endsection
