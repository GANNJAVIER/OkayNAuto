@extends('layouts.app')

@section('title', 'Add product')

@section('content')
    <x-page-header title="Add product" :breadcrumbs="['Inventory' => null, 'Products' => route('inventory.products.index'), 'Add' => null]" />

    <form method="POST" action="{{ route('inventory.products.store') }}">
        @csrf
        @include('inventory.products._form')
        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="{{ route('inventory.products.index') }}" class="btn btn-light">Cancel</a>
            <button class="btn btn-primary">Save product</button>
        </div>
    </form>
@endsection
