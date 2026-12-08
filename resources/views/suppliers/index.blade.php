@extends('layouts.app')

@section('title', 'Suppliers')

@section('content')
    <x-page-header title="Suppliers" subtitle="Supplier profiles, agents, payment terms and balances."
        :breadcrumbs="['Suppliers' => null, 'Supplier list' => null]">
        @include('suppliers._preview-states')
        <a href="{{ route('suppliers.comparison.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left-right"></i> Price comparison</a>
        <a href="{{ route('suppliers.create') }}" class="btn btn-primary"><i class="bi bi-plus-lg"></i> Add supplier</a>
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Active suppliers" :value="$stats['active']" icon="truck" variant="primary" :hint="$stats['inactive'].' inactive'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Total payable" :value="\App\Support\Format::money($stats['balance'])" icon="wallet2" variant="warning" hint="Unpaid supplier invoices" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Overdue" :value="\App\Support\Format::money($stats['overdue'])" icon="exclamation-octagon" variant="danger"
                :hint="$stats['overdue_suppliers'].' '.\Illuminate\Support\Str::plural('supplier', $stats['overdue_suppliers'])" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Products with suppliers" :value="$stats['products']" icon="box-seam" variant="success" hint="See price comparison" />
        </div>
    </div>

    @if ($loadError)
        @include('suppliers._load-error', ['what' => 'suppliers'])
    @else
        <x-card flush>
            <div class="px-3 py-2 border-bottom d-print-none">
                <x-filter-bar placeholder="Name, code, phone or agent…">
                    <select name="term" class="form-select form-select-sm w-auto" aria-label="Payment terms">
                        <option value="">All terms</option>
                        @foreach (\App\Enums\PaymentTerm::options() as $value => $label)
                            <option value="{{ $value }}" @selected(request('term') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select name="status" class="form-select form-select-sm w-auto" aria-label="Status">
                        <option value="">All statuses</option>
                        @foreach (\App\Enums\SupplierStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                    @if ($filtered)
                        <a href="{{ route('suppliers.index') }}" class="btn btn-sm btn-link">Clear</a>
                    @endif
                </x-filter-bar>
            </div>

            <x-data-table>
                <x-slot:head>
                    <th>Supplier</th>
                    <th>Primary agent</th>
                    <th>Terms</th>
                    <th class="ona-num">Products</th>
                    <th class="ona-num">Balance</th>
                    <th>Status</th>
                    <th class="text-end position-relative"><span class="visually-hidden">Actions</span></th>
                </x-slot:head>

                @forelse ($suppliers as $supplier)
                    <tr @class(['text-secondary' => $supplier->status === \App\Enums\SupplierStatus::Inactive])>
                        <td>
                            <a href="{{ route('suppliers.show', $supplier->id) }}" class="fw-semibold">{{ $supplier->name }}</a>
                            <div class="small text-secondary">{{ $supplier->code }} &middot; {{ $supplier->phone }}</div>
                        </td>
                        <td>
                            @if ($supplier->primary_agent)
                                {{ $supplier->primary_agent->name }}
                                <div class="small text-secondary">{{ $supplier->primary_agent->phone }}</div>
                            @else
                                <span class="small text-secondary fst-italic">No agent</span>
                            @endif
                        </td>
                        <td><x-status-badge :status="$supplier->payment_term" class="border" /></td>
                        <td class="ona-num">{{ $supplier->products_count }}</td>
                        <td class="ona-num">
                            @money($supplier->balance)
                            @if ($supplier->overdue > 0)
                                <div class="small text-danger">@money($supplier->overdue) overdue</div>
                            @elseif ($supplier->open_invoices)
                                <div class="small text-secondary">{{ $supplier->open_invoices }} open {{ \Illuminate\Support\Str::plural('invoice', $supplier->open_invoices) }}</div>
                            @endif
                        </td>
                        <td><x-status-badge :status="$supplier->status" /></td>
                        <td class="text-end">
                            <div class="dropdown">
                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions for {{ $supplier->name }}">
                                    <i class="bi bi-three-dots"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li><a class="dropdown-item" href="{{ route('suppliers.show', $supplier->id) }}"><i class="bi bi-eye me-2"></i>View details</a></li>
                                    <li><a class="dropdown-item" href="{{ route('suppliers.edit', $supplier->id) }}"><i class="bi bi-pencil me-2"></i>Edit</a></li>
                                    @if ($supplier->balance > 0)
                                        <li><a class="dropdown-item" href="{{ route('suppliers.payables.index', ['supplier' => $supplier->id, 'status' => 'open']) }}"><i class="bi bi-cash-coin me-2"></i>Pay invoices</a></li>
                                    @endif
                                    <li><hr class="dropdown-divider"></li>
                                    <li>
                                        @include('suppliers._status-action', ['supplier' => $supplier, 'class' => 'dropdown-item'])
                                    </li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7">
                            @if ($filtered)
                                <x-empty-state icon="search" title="No suppliers match your filters">
                                    Try another name or <a href="{{ route('suppliers.index') }}">clear the filters</a>.
                                </x-empty-state>
                            @else
                                <x-empty-state icon="truck" title="No suppliers yet">
                                    Add the suppliers you order from, with their agents and payment terms.
                                    <div class="mt-3"><a href="{{ route('suppliers.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> Add supplier</a></div>
                                </x-empty-state>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </x-data-table>

            @if ($suppliers->isNotEmpty())
                <x-slot:footer>
                    <span class="small text-secondary">Showing {{ $suppliers->count() }} {{ \Illuminate\Support\Str::plural('supplier', $suppliers->count()) }}</span>
                </x-slot:footer>
            @endif
        </x-card>
    @endif
@endsection

@push('modals')
    @include('suppliers._confirm-modal')
@endpush

@push('scripts')
    @vite('resources/js/pages/suppliers.js')
@endpush
