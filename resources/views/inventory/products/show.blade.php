@extends('layouts.app')

@section('title', $product->name)

@section('content')
    <x-page-header :title="$product->name" :subtitle="$product->brand.' · '.$product->part_number"
        :breadcrumbs="['Inventory' => null, 'Products' => route('inventory.products.index'), $product->name => null]">
        <a href="{{ route('inventory.products.edit', $product->id) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit</a>
    </x-page-header>

    <div class="row g-3 mb-3">
        <div class="col-sm-4"><x-stat-card label="On hand" :value="$product->stock.' '.$product->unit" icon="box-seam" /></div>
        <div class="col-sm-4"><x-stat-card label="Selling price" :value="\App\Support\Format::money($product->price)" icon="tag" variant="success" /></div>
        <div class="col-sm-4"><x-stat-card label="Cost" :value="\App\Support\Format::money($product->cost)" icon="wallet2" variant="secondary" hint="Owner only" /></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-6">
            <x-card title="Supplier costs" flush class="h-100">
                <x-data-table>
                    <x-slot:head><th>Supplier</th><th>Terms</th><th class="ona-num">Cost</th></x-slot:head>
                    @foreach ($product->suppliers->sortBy('cost') as $supplier)
                        <tr>
                            <td>{{ $supplier->name }} @if ($loop->first)<span class="badge text-bg-success ms-1">Lowest</span>@endif</td>
                            <td>{{ $supplier->terms }}</td>
                            <td class="ona-num">@money($supplier->cost)</td>
                        </tr>
                    @endforeach
                </x-data-table>
            </x-card>
        </div>
        <div class="col-lg-6">
            <x-card title="Details" class="mb-3">
                <dl class="row mb-0 small">
                    <dt class="col-5">SKU</dt><dd class="col-7">{{ $product->sku }}</dd>
                    <dt class="col-5">Category</dt><dd class="col-7">{{ $product->category }}</dd>
                    <dt class="col-5">Base unit</dt><dd class="col-7">{{ $product->unit }}</dd>
                    @foreach ($product->unit_conversions as $conversion)
                        <dt class="col-5">Conversion</dt><dd class="col-7">1 {{ $conversion->from_unit }} = {{ $conversion->quantity }} {{ $conversion->to_unit }}</dd>
                    @endforeach
                </dl>
            </x-card>
            <x-card title="Price history" flush>
                <x-data-table>
                    <x-slot:head><th>Effective</th><th class="ona-num">Cost</th><th class="ona-num">Price</th></x-slot:head>
                    @foreach ($product->price_history as $entry)
                        <tr><td>@date($entry->date)</td><td class="ona-num">@money($entry->cost)</td><td class="ona-num">@money($entry->price)</td></tr>
                    @endforeach
                </x-data-table>
            </x-card>
        </div>
    </div>
@endsection
