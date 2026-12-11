@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <x-page-header title="Dashboard" :subtitle="'Overview for '.now()->format('l, F j, Y')" />

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Today's sales" :value="\App\Support\Format::money($stats['sales_today'])" icon="cash-stack" variant="success" :hint="$stats['transactions_today'].' transactions'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Customer receivables" :value="\App\Support\Format::money($stats['receivables'])" icon="people" variant="primary" :hint="\App\Support\Format::money($stats['overdue_receivables']).' overdue'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Supplier payables" :value="\App\Support\Format::money($stats['payables_due'])" icon="truck" variant="warning" hint="Unpaid supplier invoices" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Low-stock items" :value="$stats['low_stock_count']" icon="exclamation-triangle" variant="danger" hint="Threshold pending approval" />
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-8">
            <x-card title="Sales, last 7 days" class="h-100">
                <x-chart type="line" currency :labels="$daily_sales['labels']"
                    :datasets="[['label' => 'Sales', 'data' => $daily_sales['values'], 'fill' => false]]"
                    :options="['plugins' => ['legend' => ['display' => false]]]" />
            </x-card>
        </div>
        <div class="col-xl-4">
            <x-card title="Receivables aging" class="h-100">
                <x-chart type="doughnut" currency :labels="$aging['labels']" :datasets="[['data' => $aging['values']]]"
                    :options="['plugins' => ['legend' => ['position' => 'bottom']]]" />
            </x-card>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <x-card title="Best sellers this month" flush class="h-100">
                <x-slot:actions><a href="{{ route('reports.show', 'sales') }}" class="small">Sales report</a></x-slot:actions>
                <x-data-table>
                    <x-slot:head><th>Product</th><th class="ona-num">Qty sold</th><th class="ona-num">Revenue</th></x-slot:head>
                    @foreach ($best_sellers as $item)
                        <tr>
                            <td>{{ $item->product }}</td>
                            <td class="ona-num">{{ $item->quantity }}</td>
                            <td class="ona-num">@money($item->revenue)</td>
                        </tr>
                    @endforeach
                </x-data-table>
            </x-card>
        </div>
        <div class="col-lg-6">
            <x-card title="Low-stock items" flush class="h-100">
                <x-slot:actions><a href="{{ route('purchasing.orders.create') }}" class="small">Create purchase order</a></x-slot:actions>
                <x-data-table>
                    <x-slot:head><th>Product</th><th>Category</th><th class="ona-num">On hand</th></x-slot:head>
                    @forelse ($low_stock as $product)
                        <tr>
                            <td><a href="{{ route('inventory.products.show', $product->id) }}">{{ $product->name }}</a></td>
                            <td class="text-secondary">{{ $product->category }}</td>
                            <td class="ona-num"><span class="badge text-bg-{{ $product->stock === 0 ? 'danger' : 'warning' }}">{{ $product->stock }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><x-empty-state icon="check2-circle" title="All stock levels are fine" /></td></tr>
                    @endforelse
                </x-data-table>
            </x-card>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-5">
            <x-card title="Recent transactions" flush class="h-100">
                <x-slot:actions><a href="{{ route('sales.index') }}" class="small">View all</a></x-slot:actions>
                <x-data-table>
                    <x-slot:head><th>Receipt</th><th>Customer</th><th>Type</th><th class="ona-num">Total</th></x-slot:head>
                    @foreach ($recent_sales as $sale)
                        <tr>
                            <td><a href="{{ route('sales.show', $sale->id) }}">{{ $sale->reference }}</a></td>
                            <td>{{ $sale->customer }}</td>
                            <td><x-status-badge :status="$sale->payment_type" /></td>
                            <td class="ona-num">@money($sale->total)</td>
                        </tr>
                    @endforeach
                </x-data-table>
            </x-card>
        </div>
        <div class="col-md-6 col-xl-4">
            <x-card title="Supplier payments due" flush class="h-100">
                <x-slot:actions><a href="{{ route('suppliers.payables.index') }}" class="small">Payables</a></x-slot:actions>
                <ul class="list-group list-group-flush">
                    @foreach ($payables_due as $payable)
                        <li class="list-group-item d-flex justify-content-between align-items-center">
                            <div>
                                <a href="{{ route('suppliers.payables.show', $payable->id) }}" class="fw-semibold">{{ $payable->supplier }}</a>
                                <div class="small text-secondary">Due @date($payable->due_date) &middot; {{ $payable->invoice }}</div>
                            </div>
                            <div class="text-end">
                                <div class="ona-tabular">@money($payable->balance)</div>
                                <x-status-badge :status="$payable->status" />
                            </div>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>
        <div class="col-md-6 col-xl-3">
            <x-card title="Recent deliveries" flush class="h-100">
                <ul class="list-group list-group-flush">
                    @foreach ($recent_deliveries as $delivery)
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between">
                                <span class="fw-semibold">{{ $delivery->reference }}</span>
                                <span class="small text-secondary">@date($delivery->date)</span>
                            </div>
                            <div class="small text-secondary">{{ $delivery->supplier }} &middot; {{ $delivery->accepted }} accepted @if ($delivery->rejected) &middot; <span class="text-danger">{{ $delivery->rejected }} rejected</span>@endif</div>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>
    </div>
@endsection
