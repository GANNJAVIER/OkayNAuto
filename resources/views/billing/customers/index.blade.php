@extends('layouts.app')

@section('title', 'Customers')

@section('content')
    <x-page-header title="Customers" subtitle="Trusted customers who can buy on credit, and what they owe"
        :breadcrumbs="['Customers & Billing' => null, 'Customers' => null]">
        @canopen('billing.payments.create')<a href="{{ route('billing.payments.create') }}" class="btn btn-outline-secondary"><i class="bi bi-cash-coin"></i> Receive payment</a>@endcanopen
        @canopen('billing.customers.create')<a href="{{ route('billing.customers.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Add customer</a>@endcanopen
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Receivables" :value="\App\Support\Format::money($summary['receivables'])" icon="people" variant="primary"
                :hint="$summary['customers'].' trusted customers'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Overdue" :value="\App\Support\Format::money($summary['overdue'])" icon="exclamation-octagon" variant="danger"
                hint="Unpaid after the bill's due date" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="On credit hold" :value="$summary['on_hold']" icon="slash-circle" variant="warning" hint="Overdue; no new credit without owner approval" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Advances held" :value="\App\Support\Format::money($summary['advances'])" icon="wallet2" variant="success" hint="Paid ahead by customers" />
        </div>
    </div>

    <x-card flush>
        <x-slot:actions>
            <x-filter-bar placeholder="Search name, contact or phone…">
                <select name="status" class="form-select form-select-sm w-auto" aria-label="Status">
                    <option value="">All customers</option>
                    <option value="hold" @selected(request('status') === 'hold')>On credit hold</option>
                    @foreach (\App\Enums\BalanceStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </x-filter-bar>
        </x-slot:actions>

        <x-data-table>
            <x-slot:head>
                <th>Customer</th>
                <th>Contact</th>
                <th class="ona-num">Balance</th>
                <th class="ona-num">Overdue</th>
                <th>Oldest due</th>
                <th>Status</th>
            </x-slot:head>
            @forelse ($customers as $customer)
                <tr>
                    <td>
                        <a href="{{ route('billing.customers.show', $customer->id) }}" class="fw-semibold">{{ $customer->name }}</a>
                        @if ($customer->credit_hold)
                            <div><x-status-badge label="Credit hold" variant="warning" /></div>
                        @endif
                    </td>
                    <td>
                        {{ $customer->contact_person }}
                        <div class="small text-secondary">{{ $customer->phone }}</div>
                    </td>
                    <td class="ona-num">
                        @money($customer->balance)
                        @if ($customer->advance > 0)
                            <div class="small text-success">Advance @money($customer->advance)</div>
                        @endif
                    </td>
                    <td class="ona-num {{ $customer->overdue > 0 ? 'text-danger fw-semibold' : 'text-secondary' }}">@money($customer->overdue)</td>
                    <td>
                        @if ($customer->oldest_due)
                            @date($customer->oldest_due)
                            @if ($customer->days_overdue > 0)
                                <div class="small text-danger">{{ $customer->days_overdue }} days overdue</div>
                            @endif
                        @else
                            <span class="text-secondary">—</span>
                        @endif
                    </td>
                    <td>
                        @if ($customer->status)
                            <x-status-badge :status="$customer->status" />
                        @else
                            <span class="small text-secondary">No purchases yet</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7">
                        <x-empty-state icon="search" title="No customers match your filters">
                            <a href="{{ route('billing.customers.index') }}">Clear filters</a>
                        </x-empty-state>
                    </td>
                </tr>
            @endforelse
        </x-data-table>
        <x-pagination :items="$customers" noun="customer" />
    </x-card>
@endsection
