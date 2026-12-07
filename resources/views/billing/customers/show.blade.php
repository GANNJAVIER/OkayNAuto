@extends('layouts.app')

@section('title', $customer->name)

@section('content')
    <x-page-header :title="$customer->name" :subtitle="$customer->contact_person.' · '.$customer->contact"
        :breadcrumbs="['Customers & Billing' => null, 'Customers' => route('billing.customers.index'), $customer->name => null]">
        <a href="{{ route('billing.customers.edit', $customer->id) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit</a>
        <a href="{{ route('billing.payments.index', ['customer' => $customer->id]) }}" class="btn btn-primary"><i class="bi bi-cash-coin me-1"></i>Receive payment</a>
    </x-page-header>

    <div class="row g-3 mb-3">
        <div class="col-sm-4"><x-stat-card label="Outstanding balance" :value="\App\Support\Format::money($customer->balance)" icon="wallet2" variant="warning" /></div>
        <div class="col-sm-4"><x-stat-card label="Account status" :value="$customer->status->label()" icon="activity" :variant="$customer->status->color()" /></div>
        <div class="col-sm-4"><x-stat-card label="Credit purchases" :value="$customer->credit_restricted ? 'Restricted' : 'Allowed'" icon="credit-card" :variant="$customer->credit_restricted ? 'danger' : 'success'" /></div>
    </div>

    <x-card title="Unbilled credit purchases (current month)" flush>
        <x-slot:actions>
            <form method="POST" action="{{ route('billing.statements.store') }}">
                @csrf
                <input type="hidden" name="customer_id" value="{{ $customer->id }}">
                <input type="hidden" name="type" value="as_of">
                <button class="btn btn-sm btn-outline-primary">Generate as-of SOA</button>
            </form>
        </x-slot:actions>
        <x-data-table>
            <x-slot:head><th>Date</th><th>Receipt</th><th class="ona-num">Amount</th></x-slot:head>
            @foreach ($customer->receivables as $row)
                <tr><td>@date($row->date)</td><td>{{ $row->reference }}</td><td class="ona-num">@money($row->amount)</td></tr>
            @endforeach
            <x-slot:foot>
                <tr><th colspan="2" class="text-end">Total</th><th class="ona-num">@money($customer->receivables->sum('amount'))</th></tr>
            </x-slot:foot>
        </x-data-table>
    </x-card>
@endsection
