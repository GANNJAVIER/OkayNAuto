@extends('layouts.app')

@section('title', 'Edit '.$supplier->name)

@section('content')
    <x-page-header :title="'Edit '.$supplier->name" :subtitle="$supplier->code.' · Fields marked * are required.'"
        :breadcrumbs="['Suppliers' => route('suppliers.index'), $supplier->name => route('suppliers.show', $supplier->id), 'Edit' => null]" />

    <form method="POST" action="{{ route('suppliers.update', $supplier->id) }}" novalidate>
        @csrf
        @method('PUT')
        @include('suppliers._form', ['supplier' => $supplier])
    </form>
@endsection

@push('scripts')
    @vite('resources/js/pages/suppliers.js')
@endpush
