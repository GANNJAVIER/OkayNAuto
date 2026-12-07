@extends('layouts.app')

@section('title', $supplier->name)

@section('content')
    <x-page-header :title="$supplier->name" :subtitle="'Agent: '.$supplier->agent.' · '.$supplier->contact"
        :breadcrumbs="['Suppliers' => route('suppliers.index'), $supplier->name => null]">
        <a href="{{ route('suppliers.edit', $supplier->id) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit</a>
        <a href="{{ route('purchasing.orders.create', ['supplier' => $supplier->id]) }}" class="btn btn-primary"><i class="bi bi-cart-plus me-1"></i>New purchase order</a>
    </x-page-header>

    <div class="row g-3 mb-3">
        <div class="col-sm-4"><x-stat-card label="Payment terms" :value="$supplier->terms->label()" icon="calendar-check" /></div>
        <div class="col-sm-4"><x-stat-card label="Outstanding balance" :value="\App\Support\Format::money($supplier->balance)" icon="wallet2" variant="warning" /></div>
        <div class="col-sm-4"><x-stat-card label="Products supplied" :value="$supplier->products_count" icon="box-seam" variant="info" /></div>
    </div>

    <x-card title="Supplier products and costs" flush>
        <x-data-table>
            <x-slot:head><th>Product</th><th>Last ordered</th><th class="ona-num">Cost</th></x-slot:head>
            @foreach ($supplier->products as $product)
                <tr><td>{{ $product->product }}</td><td>@date($product->last_ordered)</td><td class="ona-num">@money($product->cost)</td></tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection
