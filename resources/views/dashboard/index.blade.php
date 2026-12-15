@extends('layouts.app')
@use('App\Support\Period')

@section('title', 'Dashboard')

@section('content')
    <x-page-header title="Dashboard" :subtitle="'Overview for '.\Illuminate\Support\Carbon::parse(\App\Support\SampleData::TODAY)->format('l, F j, Y')">
        <x-period-picker :period="$period" />
    </x-page-header>

    <p class="small text-secondary mb-3">
        Sales figures: <strong class="text-body">{{ $period->name() }}</strong>, {{ $period->dates() }}.
        Net sales are after discounts and refunds; cancelled sales do not count.
    </p>

    @php
        $salesHint = $stats['sales_count'].' '.\Illuminate\Support\Str::plural('sale', $stats['sales_count']);
        if ($stats['discounts_and_refunds'] > 0) {
            $salesHint .= ' · '.\App\Support\Format::money($stats['discounts_and_refunds']).' discounts & refunds';
        }
        $paceLabel = $pace['day'].' sales are '.$pace['percent'].'% of the best day in the chart, '.$pace['best_day'];
        $shortcuts = [
            ['New sale', 'sales.create', 'receipt', 'blue'],
            ['Receive delivery', 'purchasing.deliveries.create', 'truck', 'green'],
            ['Add product', 'inventory.products.create', 'box-seam', 'orange'],
            ['Record payment', 'billing.payments.create', 'wallet2', 'indigo'],
            ['Purchase order', 'purchasing.orders.create', 'cart-plus', 'teal'],
            ['Reports', 'reports.index', 'bar-chart-line', 'purple'],
        ];
    @endphp

    {{-- Instrument cluster: the period's net sales, a speedometer and shortcuts. --}}
    <section class="ona-hero mb-4" aria-label="Sales at a glance">
        <x-car-art class="ona-hero__car" />
        <div class="ona-hero__body">
            <div class="ona-hero__figure">
                <div class="ona-hero__label">Net sales, {{ mb_strtolower($period->name()) }}</div>
                <div class="ona-hero__value">@money($stats['net_sales'])</div>
                <div class="ona-hero__hint">{{ $salesHint }}</div>
            </div>
            <div class="ona-hero__gauge">
                <x-gauge :percent="$pace['percent']" :label="$paceLabel" />
                <div class="ona-hero__readout">
                    <strong>{{ $pace['percent'] }}%</strong>
                    <span>{{ $pace['day'] }} vs best day ({{ $pace['best_day'] }})</span>
                </div>
            </div>
        </div>
        <nav class="ona-shortcuts d-print-none" aria-label="Shortcuts">
            @foreach (array_filter($shortcuts, fn ($s) => \App\Support\Access::route($s[1])) as [$name, $route, $icon, $tint])
                <a href="{{ route($route) }}" class="ona-shortcut">
                    <span class="ona-tile ona-tile--{{ $tint }}" aria-hidden="true"><i class="bi bi-{{ $icon }}"></i></span>
                    <span>{{ $name }}</span>
                </a>
            @endforeach
        </nav>
    </section>

    {{-- FR-ADM-11: the owner sees the last successful backup, and a reminder when it is too old. --}}
    @if ($backup)
        <div @class(['alert d-flex flex-wrap align-items-center gap-3 py-2', 'alert-warning' => $backup->due, 'alert-light border' => ! $backup->due]) data-backup-status>
            <i @class(['bi fs-5', 'bi-exclamation-triangle' => $backup->due, 'bi-shield-check text-success' => ! $backup->due])></i>
            <div class="flex-grow-1 small">
                @if ($backup->at)
                    <strong>Last backup:</strong> {{ $backup->at->format('M d, Y g:i A') }}
                    ({{ $backup->days === 0 ? 'today' : $backup->days.' '.\Illuminate\Support\Str::plural('day', $backup->days).' ago' }}).
                @else
                    <strong>No backup has been made yet.</strong>
                @endif
                @if ($backup->due)
                    Back up the database now: the reminder is set for every {{ $backup->reminder_days }} {{ \Illuminate\Support\Str::plural('day', $backup->reminder_days) }}.
                @endif
            </div>
            @canopen('admin.backups.index')
                <a href="{{ route('admin.backups.index') }}" @class(['btn btn-sm', 'btn-warning' => $backup->due, 'btn-outline-secondary' => ! $backup->due])>
                    <i class="bi bi-database-down"></i> {{ $backup->due ? 'Back up now' : 'Backups' }}
                </a>
            @endcanopen
        </div>
    @endif

    {{-- Each panel only for the roles that work with it (Roles & Permissions). --}}
    @php
        $seeBilling = auth()->user()->can('billing_payments');
        $seePayables = auth()->user()->can('purchasing_manage');
        $seeStock = auth()->user()->can('inventory_view');
    @endphp

    @if ($seeBilling || $seePayables || $seeStock)
        <div class="row g-3 mb-4">
            @if ($seeBilling)
                <div class="col-md">
                    <x-stat-card label="Customer receivables" :value="\App\Support\Format::money($stats['receivables'])" icon="people" variant="primary" :hint="\App\Support\Format::money($stats['overdue_receivables']).' overdue'" />
                </div>
            @endif
            @if ($seePayables)
                <div class="col-md">
                    <x-stat-card label="Supplier payables" :value="\App\Support\Format::money($stats['payables_due'])" icon="truck" variant="warning" hint="Unpaid supplier invoices" />
                </div>
            @endif
            @if ($seeStock)
                <div class="col-md">
                    <x-stat-card label="Low-stock items" :value="$stats['low_stock_count']" icon="exclamation-triangle" variant="danger" hint="At or below each product's low-stock level" />
                </div>
            @endif
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div @class(['col-xl-8' => $seeBilling, 'col-12' => ! $seeBilling])>
            @php($salesTitle = 'Net sales, '.Period::describe($daily_sales['from'], $daily_sales['to']))
            <x-card :title="$salesTitle" class="h-100">
                <x-chart :label="$salesTitle" type="line" currency :labels="$daily_sales['labels']"
                    :datasets="[['label' => 'Net sales', 'data' => $daily_sales['values'], 'fill' => true]]"
                    :options="['plugins' => ['legend' => ['display' => false]]]" />
            </x-card>
        </div>
        @if ($seeBilling)
            <div class="col-xl-4">
                <x-card title="Receivables aging" class="h-100">
                    <x-chart label="Receivables aging" type="doughnut" currency :labels="$aging['labels']" :datasets="[['data' => $aging['values']]]"
                        :options="['plugins' => ['legend' => ['position' => 'bottom']]]" />
                </x-card>
            </div>
        @endif
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <x-card :title="'Best sellers, '.mb_strtolower($period->name())" flush class="h-100">
                <x-slot:actions>
                    @canopen('reports.show')<a href="{{ route('reports.show', ['sales', 'period' => $period->key] + ($period->key === 'custom' ? ['from' => $period->from, 'to' => $period->to] : [])) }}#report-products" class="small">Sales report</a>@endcanopen
                </x-slot:actions>
                <x-data-table>
                    <x-slot:head><th>Product</th><th class="ona-num">Qty sold</th><th class="ona-num">Sales</th></x-slot:head>
                    @forelse ($best_sellers as $item)
                        <tr>
                            <td>{{ $item->product }}</td>
                            <td class="ona-num">{{ $item->quantity }}</td>
                            <td class="ona-num">@money($item->sales)</td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><x-empty-state icon="receipt" title="No sales in this period" /></td></tr>
                    @endforelse
                </x-data-table>
            </x-card>
        </div>
        @if ($seeStock)
        <div class="col-lg-6">
            <x-card title="Low-stock items" flush class="h-100">
                <x-slot:actions>@canopen('purchasing.orders.create')<a href="{{ route('purchasing.orders.create', ['product' => $low_stock->pluck('id')->all()]) }}" class="small">Create purchase order</a>@endcanopen</x-slot:actions>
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
        @endif
    </div>

    <div class="row g-3">
        @canopen('sales.index')
        <div class="col-xl">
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
        @endcanopen
        @if ($seePayables)
        <div class="col-md col-xl-4">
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
        @endif
        @canopen('purchasing.deliveries.show')
        <div class="col-md col-xl-3">
            <x-card title="Recent deliveries" flush class="h-100">
                <ul class="list-group list-group-flush">
                    @foreach ($recent_deliveries as $delivery)
                        <li class="list-group-item">
                            <div class="d-flex justify-content-between">
                                <a href="{{ route('purchasing.deliveries.show', $delivery->id) }}" class="fw-semibold">{{ $delivery->number }}</a>
                                <span class="small text-secondary">@date($delivery->date)</span>
                            </div>
                            <div class="small text-secondary">{{ $delivery->supplier }} &middot; {{ $delivery->accepted }} accepted @if ($delivery->rejected) &middot; <span class="text-danger">{{ $delivery->rejected }} rejected</span>@endif</div>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        </div>
        @endcanopen
    </div>
@endsection
