{{--
    Chart.js canvas, initialised by resources/js/components/charts.js.
    <x-chart type="bar" :labels="$labels" :datasets="[['label' => 'Sales', 'data' => $values]]" currency />
--}}
@props(['type' => 'bar', 'labels' => [], 'datasets' => [], 'options' => [], 'height' => 280, 'currency' => false])

@php
    $config = [
        'type' => $type,
        'data' => ['labels' => $labels, 'datasets' => $datasets],
        'options' => (object) $options,
    ];
@endphp

<div style="position: relative; height: {{ $height }}px">
    <canvas {{ $attributes }} data-currency="{{ $currency ? 'true' : 'false' }}" data-chart="{{ json_encode($config) }}"></canvas>
</div>
