@extends('layouts.app')

@section('title', 'Customers')

@section('content')
    <x-page-header title="Customers" subtitle="Owner-approved trusted customers with credit accounts."
        :breadcrumbs="['Customers & Billing' => null, 'Customers' => null]">
        <a href="{{ route('billing.customers.create') }}" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>Add customer</a>
    </x-page-header>

    <x-card flush>
        <x-slot:actions><x-filter-bar placeholder="Customer or contact person" /></x-slot:actions>
        <x-data-table>
            <x-slot:head><th>Customer</th><th>Contact person</th><th>Contact</th><th>Approved</th><th class="ona-num">Balance</th><th>Status</th><th>Credit</th></x-slot:head>
            @foreach ($customers as $customer)
                <tr>
                    <td><a href="{{ route('billing.customers.show', $customer->id) }}" class="fw-semibold">{{ $customer->name }}</a></td>
                    <td>{{ $customer->contact_person }}</td>
                    <td>{{ $customer->contact }}</td>
                    <td>@date($customer->approved_at)</td>
                    <td class="ona-num">@money($customer->balance)</td>
                    <td><x-status-badge :status="$customer->status" /></td>
                    <td>
                        @if ($customer->credit_restricted)
                            <span class="text-danger small"><i class="bi bi-lock-fill me-1"></i>Restricted</span>
                        @else
                            <span class="text-success small"><i class="bi bi-unlock me-1"></i>Allowed</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection
