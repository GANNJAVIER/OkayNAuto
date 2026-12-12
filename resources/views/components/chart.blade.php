{{--
    Chart.js canvas, initialised by resources/js/components/charts.js.
    <x-chart label="Net sales, this week" type="bar" :labels="$labels" :datasets="[['label' => 'Sales', 'data' => $values]]" currency />

    label names the chart for screen readers (usually the card title). A canvas has
    no text of its own, so its aria-label also carries the figures in words
    (App\Support\ChartSummary); the same words show if the chart cannot draw.
--}}
@use('App\Support\ChartSummary')
@props(['label', 'type' => 'bar', 'labels' => [], 'datasets' => [], 'options' => [], 'height' => 280, 'currency' => false])

@php
    $config = [
        'type' => $type,
        'data' => ['labels' => $labels, 'datasets' => $datasets],
        'options' => (object) $options,
    ];
    $summary = ChartSummary::describe($type, $labels, $datasets, $currency);
@endphp

<div style="position: relative; height: {{ $height }}px">
    <canvas {{ $attributes }} role="img" aria-label="{{ $label }}. {{ $summary }}"
        data-currency="{{ $currency ? 'true' : 'false' }}" data-chart="{{ json_encode($config) }}">
        <p>{{ $label }}. {{ $summary }}</p>
    </canvas>
</div>
