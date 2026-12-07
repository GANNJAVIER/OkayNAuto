@extends('layouts.app')

@section('title', 'Edit '.$supplier->name)

@section('content')
    <x-page-header :title="'Edit '.$supplier->name"
        :breadcrumbs="['Suppliers' => route('suppliers.index'), $supplier->name => route('suppliers.show', $supplier->id), 'Edit' => null]" />

    <form method="POST" action="{{ route('suppliers.update', $supplier->id) }}">
        @csrf
        @method('PUT')
        @include('suppliers._form')
        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="{{ route('suppliers.show', $supplier->id) }}" class="btn btn-light">Cancel</a>
            <button class="btn btn-primary">Save changes</button>
        </div>
    </form>
@endsection
