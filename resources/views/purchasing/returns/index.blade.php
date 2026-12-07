@extends('layouts.app')

@section('title', 'Supplier returns')

@section('content')
    <x-page-header title="Supplier returns" subtitle="Damaged or incorrect items returned to suppliers."
        :breadcrumbs="['Purchasing' => null, 'Supplier returns' => null]" />

    <x-card flush>
        <x-data-table>
            <x-slot:head><th>Reference</th><th>Supplier</th><th>Delivery</th><th>Product</th><th class="ona-num">Qty</th><th>Reason</th><th>Date</th><th>Status</th></x-slot:head>
            @forelse ($returns as $return)
                <tr>
                    <td class="fw-semibold">{{ $return->reference }}</td>
                    <td>{{ $return->supplier }}</td>
                    <td>{{ $return->delivery }}</td>
                    <td>{{ $return->product }}</td>
                    <td class="ona-num">{{ $return->quantity }}</td>
                    <td>{{ $return->reason }}</td>
                    <td>@date($return->date)</td>
                    <td><x-status-badge :label="$return->status" :variant="$return->status === 'Replaced' ? 'success' : 'warning'" /></td>
                </tr>
            @empty
                <tr><td colspan="8"><x-empty-state icon="arrow-return-left" title="No supplier returns" /></td></tr>
            @endforelse
        </x-data-table>
    </x-card>
@endsection
