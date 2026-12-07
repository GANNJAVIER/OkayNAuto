@extends('layouts.app')

@section('title', 'Add customer')

@section('content')
    <x-page-header title="Add customer" :breadcrumbs="['Customers & Billing' => null, 'Customers' => route('billing.customers.index'), 'Add' => null]" />

    <form method="POST" action="{{ route('billing.customers.store') }}">
        @csrf
        @include('billing.customers._form')
        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="{{ route('billing.customers.index') }}" class="btn btn-light">Cancel</a>
            <button class="btn btn-primary">Submit for approval</button>
        </div>
    </form>
@endsection
