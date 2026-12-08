@extends('layouts.app')

@section('title', 'Edit '.$customer->name)

@section('content')
    <x-page-header :title="'Edit '.$customer->name"
        :breadcrumbs="['Customers & Billing' => null, 'Customers' => route('billing.customers.index'), $customer->name => route('billing.customers.show', $customer->id), 'Edit' => null]" />

    <form method="POST" action="{{ route('billing.customers.update', $customer->id) }}">
        @csrf
        @method('PUT')

        @include('billing.customers._form')

        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="{{ route('billing.customers.show', $customer->id) }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-primary">Save changes</button>
        </div>
    </form>
@endsection
