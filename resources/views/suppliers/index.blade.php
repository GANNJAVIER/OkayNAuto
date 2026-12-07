@extends('layouts.app')

@section('title', 'Suppliers')

@section('content')
    <x-page-header title="Suppliers" subtitle="Supplier profiles, agents and payment terms."
        :breadcrumbs="['Suppliers' => null, 'Supplier list' => null]">
        <a href="{{ route('suppliers.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg me-1"></i>Add supplier</a>
    </x-page-header>

    <div class="row g-3">
        <div class="col-xl-8">
            <x-card flush>
                <x-slot:actions><x-filter-bar placeholder="Supplier or agent" /></x-slot:actions>
                <x-data-table>
                    <x-slot:head><th>Supplier</th><th>Agent</th><th>Contact</th><th>Terms</th><th class="ona-num">Products</th><th class="ona-num">Balance</th></x-slot:head>
                    @foreach ($suppliers as $supplier)
                        <tr>
                            <td><a href="{{ route('suppliers.show', $supplier->id) }}" class="fw-semibold">{{ $supplier->name }}</a></td>
                            <td>{{ $supplier->agent }}</td>
                            <td>{{ $supplier->contact }}</td>
                            <td>{{ $supplier->terms->label() }}</td>
                            <td class="ona-num">{{ $supplier->products_count }}</td>
                            <td class="ona-num">@money($supplier->balance)</td>
                        </tr>
                    @endforeach
                </x-data-table>
            </x-card>
        </div>
        <div class="col-xl-4">
            <x-card title="Cost comparison: Engine Oil 10W-40" flush>
                <x-data-table>
                    <x-slot:head><th>Supplier</th><th>Terms</th><th class="ona-num">Cost</th></x-slot:head>
                    @foreach ($comparison->sortBy('cost') as $row)
                        <tr>
                            <td>{{ $row->supplier }} @if ($loop->first)<span class="badge text-bg-success ms-1">Lowest</span>@endif</td>
                            <td>{{ $row->terms->label() }}</td>
                            <td class="ona-num">@money($row->cost)</td>
                        </tr>
                    @endforeach
                </x-data-table>
            </x-card>
        </div>
    </div>
@endsection
