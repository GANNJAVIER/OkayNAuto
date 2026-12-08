@extends('layouts.app')

@section('title', 'Edit '.$product->name)

@section('content')
    <x-page-header :title="'Edit '.$product->name" :subtitle="$product->sku.' · '.$product->brand"
        :breadcrumbs="['Inventory' => null, 'Products' => route('inventory.products.index'), $product->name => route('inventory.products.show', $product->id), 'Edit' => null]" />

    <form method="POST" action="{{ route('inventory.products.update', $product->id) }}">
        @csrf
        @method('PUT')

        @include('inventory.products._form')

        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="{{ route('inventory.products.show', $product->id) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Save changes</button>
        </div>
    </form>
@endsection
