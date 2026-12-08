@extends('layouts.app')

@section('title', 'Add customer')

@section('content')
    <x-page-header title="Add customer" subtitle="Only owner-approved customers can buy on credit"
        :breadcrumbs="['Customers & Billing' => null, 'Customers' => route('billing.customers.index'), 'Add customer' => null]" />

    <form method="POST" action="{{ route('billing.customers.store') }}">
        @csrf

        @include('billing.customers._form')

        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="{{ route('billing.customers.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Save customer</button>
        </div>
    </form>
@endsection
