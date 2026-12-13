@extends('layouts.app')

@section('title', $info['title'].' report')

@use('App\Support\Format')
@use('App\Support\SampleData')
@use('App\Services\Reports\ReportService')

@php
    // The page's dates, kept by the tabs, the grouping links and every Export CSV link.
    $dateQuery = match ($info['period']) {
        'range' => array_filter(['period' => $period->key, 'from' => $period->key === 'custom' ? $period->from : null, 'to' => $period->key === 'custom' ? $period->to : null]),
        'month' => ['month' => $options['month']],
        default => [],
    };
    $exportQuery = $dateQuery + array_filter(['by' => $options['by'] ?? null]);
    $dates = match ($info['period']) {
        'range' => $period->name().', '.$period->dates(),
        'month' => $options['label'],
        default => 'As of '.Format::date(SampleData::TODAY),
    };
@endphp

@section('content')
    <x-page-header :title="$info['title'].' report'" :subtitle="$info['about']"
        :breadcrumbs="['Reports' => route('reports.index'), $info['title'] => null]">
        @if ($info['period'] === 'range')
            <x-period-picker :period="$period" />
        @elseif ($info['period'] === 'month')
            <form method="GET" class="d-flex align-items-center gap-1 d-print-none">
                <select name="month" class="form-select form-select-sm w-auto" aria-label="Month">
                    @foreach ($options['months'] as $value => $label)
                        <option value="{{ $value }}" @selected($options['month'] === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button class="btn btn-sm btn-outline-secondary">Show</button>
            </form>
        @endif
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.print()"
            title="Print this report, or choose Save as PDF in the print dialog"><i class="bi bi-printer"></i> Print / PDF</button>
    </x-page-header>

    <ul class="nav nav-pills small mb-3 d-print-none" aria-label="Report categories">
        @foreach ($categories as $key => $other)
            @php($query = ($other['period'] === 'range' && $info['period'] === 'range') ? $dateQuery : [])
            <li class="nav-item">
                <a href="{{ route('reports.show', [$key] + $query) }}" @class(['nav-link py-1 px-2', 'active' => $key === $category])
                    @if ($key === $category) aria-current="page" @endif>
                    <i class="bi bi-{{ $other['icon'] }} me-1"></i>{{ $other['title'] }}
                </a>
            </li>
        @endforeach
    </ul>

    <div class="d-none d-print-block mb-3">
        <strong>{{ config('okaynauto.store.name') }}</strong> &middot; {{ $info['title'] }} report
    </div>

    <p class="small text-secondary mb-3">
        Dates: <strong class="text-body">{{ $dates }}</strong>.
        @if ($info['period'] === 'range')
            Tables marked "as of today" show the present state whatever the dates.
        @endif
    </p>

    <div class="row g-3 mb-4">
        @foreach ($stats as $stat)
            <div class="col-sm-6 col-xl-3">
                {{-- Cost and profit stats are left out by ReportController for roles without reports_profit. --}}
                <x-stat-card :label="$stat['label']" :icon="$stat['icon']" :variant="$stat['variant']" :hint="$stat['hint']"
                    :value="$stat['type'] === 'money' ? Format::money($stat['value']) : Format::number($stat['value'])" />
            </div>
        @endforeach
    </div>

    @if ($chart)
        <x-card :title="$chart['title']" class="mb-4">
            @if ($category === 'sales')
                <x-slot:actions>
                    <div class="btn-group btn-group-sm ona-segmented d-print-none" role="group" aria-label="Group sales">
                        @foreach (ReportService::GROUPS as $key => $label)
                            <a href="{{ route('reports.show', [$category] + $dateQuery + ['by' => $key]) }}"
                                @class(['btn', 'active' => $options['by'] === $key])
                                @if ($options['by'] === $key) aria-current="true" @endif>{{ $label }}</a>
                        @endforeach
                    </div>
                </x-slot:actions>
            @endif
            <x-chart :label="$chart['title']" :type="$chart['type']" currency :labels="$chart['labels']" :datasets="$chart['datasets']"
                :options="$chart['type'] === 'doughnut' ? ['plugins' => ['legend' => ['position' => 'bottom']]] : []" />
        </x-card>
    @endif

    @foreach ($reports as $report)
        @include('reports._report', [
            'report' => $report,
            'exportUrl' => route('reports.export', [$category, 'report' => $report->key] + $exportQuery),
        ])
    @endforeach
@endsection
