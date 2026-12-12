{{--
    Period picker: Today / This week / This month, or custom dates.
    <x-period-picker :period="$period" />   ($period = App\Support\Period::fromRequest($request))
    Other filters in the URL are kept. Hidden when printing: put $period->dates() in the page title instead.
--}}
@props(['period'])

@php
    $keep = collect(request()->query())->except(['period', 'from', 'to', 'page', 'print'])->filter(fn ($value) => is_scalar($value));
@endphp

<div {{ $attributes->class('d-flex flex-wrap align-items-center gap-2 d-print-none') }}>
    <div class="btn-group btn-group-sm" role="group" aria-label="Period">
        @foreach (\App\Support\Period::PRESETS as $key => $label)
            <a href="{{ request()->fullUrlWithQuery(['period' => $key, 'from' => null, 'to' => null, 'page' => null]) }}"
                class="btn btn-outline-secondary @if ($period->key === $key) active @endif"
                @if ($period->key === $key) aria-current="true" @endif>{{ $label }}</a>
        @endforeach
    </div>

    <form method="GET" class="d-flex flex-wrap align-items-center gap-1">
        @foreach ($keep as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <input type="hidden" name="period" value="custom">
        <input type="date" name="from" value="{{ $period->from }}" class="form-control form-control-sm w-auto" aria-label="From date" required>
        <span class="text-secondary small">to</span>
        <input type="date" name="to" value="{{ $period->to }}" class="form-control form-control-sm w-auto" aria-label="To date" required>
        <button class="btn btn-sm btn-outline-secondary @if ($period->key === 'custom') active @endif">Apply</button>
    </form>
</div>
