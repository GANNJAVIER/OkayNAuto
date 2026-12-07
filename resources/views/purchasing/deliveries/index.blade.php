@extends('layouts.app')

@section('title', 'Deliveries')

@section('content')
    <x-page-header title="Deliveries" subtitle="Stock increases only when delivered goods are accepted."
        :breadcrumbs="['Purchasing' => null, 'Deliveries' => null]">
        <a href="{{ route('purchasing.deliveries.create') }}" class="btn btn-primary"><i class="bi bi-box-arrow-in-down me-1"></i>Receive delivery</a>
    </x-page-header>

    <x-card flush>
        <x-slot:actions><x-filter-bar dates placeholder="DR, PO or supplier" /></x-slot:actions>
        <x-data-table>
            <x-slot:head><th>DR #</th><th>PO #</th><th>Supplier</th><th>Date</th><th>Received by</th><th class="ona-num">Accepted</th><th class="ona-num">Rejected</th></x-slot:head>
            @foreach ($deliveries as $delivery)
                <tr>
                    <td class="fw-semibold">{{ $delivery->reference }}</td>
                    <td>{{ $delivery->purchase_order }}</td>
                    <td>{{ $delivery->supplier }}</td>
                    <td>@date($delivery->date)</td>
                    <td>{{ $delivery->received_by }}</td>
                    <td class="ona-num text-success">{{ $delivery->accepted }}</td>
                    <td class="ona-num {{ $delivery->rejected ? 'text-danger' : '' }}">{{ $delivery->rejected }}</td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection
