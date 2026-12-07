@extends('layouts.app')

@section('title', 'Statements of account')

@section('content')
    <x-page-header title="Statements of account" subtitle="Monthly consolidated billing. Cutoff is the last day of each month."
        :breadcrumbs="['Customers & Billing' => null, 'Statements of account' => null]">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#generate-soa"><i class="bi bi-file-earmark-plus me-1"></i>Generate SOA</button>
    </x-page-header>

    <x-card flush>
        <x-slot:actions><x-filter-bar placeholder="SOA number or customer" /></x-slot:actions>
        <x-data-table>
            <x-slot:head><th>SOA #</th><th>Customer</th><th>Period</th><th>Type</th><th>Issued</th><th>Due</th><th class="ona-num">Total due</th><th>Status</th></x-slot:head>
            @foreach ($statements as $statement)
                <tr>
                    <td><a href="{{ route('billing.statements.show', $statement->id) }}" class="fw-semibold">{{ $statement->reference }}</a></td>
                    <td>{{ $statement->customer }}</td>
                    <td>{{ $statement->period }}</td>
                    <td>{{ $statement->type }}</td>
                    <td>@date($statement->issued_at)</td>
                    <td>@date($statement->due_date)</td>
                    <td class="ona-num">@money($statement->total_due)</td>
                    <td><x-status-badge :label="$statement->status" :variant="$statement->status === 'Issued' ? 'primary' : 'secondary'" /></td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection

@push('modals')
    <form method="POST" action="{{ route('billing.statements.store') }}">
        @csrf
        <x-modal id="generate-soa" title="Generate statement of account">
            <x-form.select name="customer_id" label="Customer" placeholder="Select customer" required :options="$customers->pluck('name', 'id')->all()" />
            <x-form.input name="period" label="Billing month" type="month" :value="now()->format('Y-m')" required />
            <x-form.select name="type" label="Statement type" :options="['final' => 'Final (month-end)', 'as_of' => 'Partial / as-of (does not close the month)']" />
            <x-slot:footer>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Generate</button>
            </x-slot:footer>
        </x-modal>
    </form>
@endpush
