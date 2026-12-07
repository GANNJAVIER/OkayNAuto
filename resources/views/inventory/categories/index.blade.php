@extends('layouts.app')

@section('title', 'Categories')

@section('content')
    <x-page-header title="Categories" :breadcrumbs="['Inventory' => null, 'Categories' => null]">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#add-category"><i class="bi bi-plus-lg me-1"></i>Add category</button>
    </x-page-header>

    <x-card flush>
        <x-data-table>
            <x-slot:head><th>Category</th><th class="ona-num">Products</th></x-slot:head>
            @foreach ($categories as $category)
                <tr><td>{{ $category->name }}</td><td class="ona-num">{{ $category->products_count }}</td></tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection

@push('modals')
    <form method="POST" action="{{ route('inventory.categories.store') }}">
        @csrf
        <x-modal id="add-category" title="Add category">
            <x-form.input name="name" label="Category name" required />
            <x-slot:footer>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Save</button>
            </x-slot:footer>
        </x-modal>
    </form>
@endpush
