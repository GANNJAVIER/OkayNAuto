@extends('layouts.app')

@section('title', 'Add supplier')

@section('content')
    <x-page-header title="Add supplier" subtitle="Fields marked * are required."
        :breadcrumbs="['Suppliers' => route('suppliers.index'), 'Add supplier' => null]" />

    <form method="POST" action="{{ route('suppliers.store') }}" novalidate>
        @csrf
        @include('suppliers._form', ['supplier' => null])
    </form>
@endsection

@push('scripts')
    @vite('resources/js/pages/suppliers.js')
@endpush
