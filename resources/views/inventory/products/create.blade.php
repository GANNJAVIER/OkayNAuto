@extends('layouts.app')

@section('title', 'Add product')

@section('content')
    <x-page-header title="Add product" subtitle="A new item for the catalog: its details, packs, cost and markup"
        :breadcrumbs="['Inventory' => null, 'Products' => route('inventory.products.index'), 'Add' => null]" />

    <form method="POST" action="{{ route('inventory.products.store') }}">
        @csrf

        @include('inventory.products._form')

        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="{{ route('inventory.products.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Add product</button>
        </div>
    </form>
@endsection
