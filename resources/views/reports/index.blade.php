@extends('layouts.app')

@section('title', 'Reports')

@use('App\Support\Format')

@section('content')
    <x-page-header title="Reports"
        subtitle="Every report reads the module that owns the data, so it matches that module's screens. Pick dates on each report; print, save as PDF or export to Excel (CSV)."
        :breadcrumbs="['Reports' => null]" />

    <p class="small text-secondary mb-3">This month so far: <strong class="text-body">{{ $month->dates() }}</strong>.</p>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Net sales, this month" :value="Format::money($overview['net_sales'])" icon="cash-stack" variant="success" hint="After discounts and refunds" />
        </div>
        @if ($showProfit)
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Gross profit, this month" :value="Format::money($overview['profit'])" icon="graph-up-arrow" variant="success"
                :hint="$overview['margin'] === null ? 'No sales yet' : Format::number($overview['margin'], 1).'% of net sales'" />
        </div>
        @endif
        @if ($showReceivables)
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Customer receivables" :value="Format::money($overview['receivables'])" icon="people" variant="primary" hint="As of today" />
        </div>
        @endif
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Supplier payables" :value="Format::money($overview['payables'])" icon="truck" variant="warning" hint="Unpaid invoices, as of today" />
        </div>
    </div>

    <div class="row g-3">
        @foreach ($categories as $key => $category)
            <div class="col-md-6 col-xl-4">
                <div class="card h-100 position-relative">
                    <div class="card-body d-flex gap-3">
                        <span class="ona-stat__icon bg-primary-subtle text-primary flex-shrink-0"><i class="bi bi-{{ $category['icon'] }}"></i></span>
                        <div>
                            <h2 class="h6 mb-1">
                                <a href="{{ route('reports.show', $key) }}" class="stretched-link text-body text-decoration-none">{{ $category['title'] }}</a>
                            </h2>
                            <p class="small text-secondary mb-2">{{ $category['about'] }}</p>
                            <span class="small text-secondary">
                                @switch($category['period'])
                                    @case('range') Today, this week, this month or your own dates @break
                                    @case('month') By month-end @break
                                    @default As of today
                                @endswitch
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endsection
