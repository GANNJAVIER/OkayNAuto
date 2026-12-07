@extends('layouts.app')

@section('title', 'Add supplier')

@section('content')
    <x-page-header title="Add supplier" :breadcrumbs="['Suppliers' => route('suppliers.index'), 'Add' => null]" />

    <form method="POST" action="{{ route('suppliers.store') }}">
        @csrf
        @include('suppliers._form')
        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="{{ route('suppliers.index') }}" class="btn btn-light">Cancel</a>
            <button class="btn btn-primary">Save supplier</button>
        </div>
    </form>
@endsection
