@extends('layouts.app')

@section('title', 'Returns & exchanges')

@use('App\Enums\ReturnResolution')
@use('App\Support\Format')

@section('content')
    <x-page-header title="Returns & exchanges" :subtitle="'Items brought back with their receipt, within '.config('okaynauto.return_days').' days. Only sellable items go back to stock.'"
        :breadcrumbs="['Sales' => null, 'Returns & exchanges' => null]">
        @include('partials.preview-states')
        <a href="{{ route('sales.returns.create') }}" class="btn btn-primary"><i class="bi bi-arrow-return-left"></i> New return</a>
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Returns this month" :value="$summary['count']" icon="arrow-return-left" variant="primary" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Refunded this month" :value="Format::money($summary['refunded'])" icon="cash-coin" variant="warning" hint="At the price on the original receipt" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Back to stock" :value="$summary['restocked']" icon="box-arrow-in-down" variant="success" hint="Sellable items restocked" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Set aside (damaged)" :value="$summary['set_aside']" icon="exclamation-triangle" variant="danger" hint="Not restocked" />
        </div>
    </div>

    @if ($loadError)
        @include('partials.load-error', ['what' => 'returns'])
    @else
        <x-card flush>
            <div class="px-3 py-2 border-bottom">
                <x-filter-bar dates placeholder="Return or receipt no., customer, product…">
                    <select name="resolution" class="form-select form-select-sm w-auto" aria-label="Refund or exchange">
                        <option value="">Refunds and exchanges</option>
                        @foreach (ReturnResolution::cases() as $resolution)
                            <option value="{{ $resolution->value }}" @selected(request('resolution') === $resolution->value)>{{ $resolution->label() }}s only</option>
                        @endforeach
                    </select>
                    @if ($filtered)
                        <a href="{{ route('sales.returns.index') }}" class="btn btn-sm btn-link">Clear</a>
                    @endif
                </x-filter-bar>
            </div>

            <x-data-table>
                <x-slot:head>
                    <th>Return</th>
                    <th>Receipt</th>
                    <th>Customer</th>
                    <th>Items</th>
                    <th>Condition</th>
                    <th class="ona-num">Refund</th>
                    <th>Processed by</th>
                    <th class="text-end"><span class="visually-hidden">Actions</span></th>
                </x-slot:head>

                @forelse ($returns as $return)
                    <tr>
                        <td class="text-nowrap">
                            <a href="{{ route('sales.returns.show', $return->id) }}" class="fw-semibold">{{ $return->number }}</a>
                            <div class="small text-secondary">@date($return->date, 'M d, Y g:i A')</div>
                        </td>
                        <td><a href="{{ route('sales.show', $return->sale_id) }}">{{ $return->sale_number }}</a></td>
                        <td>{{ $return->customer }}</td>
                        <td>
                            @foreach ($return->items as $item)
                                <div>{{ $item->quantity }} × {{ $item->name }} <x-status-badge :status="$item->resolution" /></div>
                            @endforeach
                        </td>
                        <td>
                            @foreach ($return->items as $item)
                                <div><x-status-badge :status="$item->condition" /></div>
                            @endforeach
                        </td>
                        <td class="ona-num">
                            {{ $return->refund_total > 0 ? Format::money($return->refund_total) : '—' }}
                            @if ($return->refund_total > 0)<div class="small text-secondary">{{ $return->refund_method }}</div>@endif
                        </td>
                        <td class="small">{{ $return->processed_by }}</td>
                        <td class="text-end">
                            <a href="{{ route('sales.returns.show', $return->id) }}" class="btn btn-sm btn-light" aria-label="View {{ $return->number }}"><i class="bi bi-chevron-right"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8">
                            @if ($filtered)
                                <x-empty-state icon="search" title="No returns match your filters">
                                    <a href="{{ route('sales.returns.index') }}">Clear the filters</a> to see every return.
                                </x-empty-state>
                            @else
                                <x-empty-state icon="arrow-return-left" title="No returns yet">
                                    When a customer brings an item back, <a href="{{ route('sales.returns.create') }}">start a return</a> from their receipt.
                                </x-empty-state>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </x-data-table>
            <x-pagination :items="$returns" noun="return" />
        </x-card>
    @endif
@endsection
