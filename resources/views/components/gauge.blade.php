{{--
    A speedometer-style gauge (half circle, ticks and a needle), for dark backgrounds.
    <x-gauge :percent="57" label="Dec 7 sales are 57% of the best day, Dec 5" />
    label is required: it is what screen readers hear.
--}}
@props(['percent', 'label'])

@php
    $p = max(0, min(100, (int) $percent));
    $gradient = 'ona-gauge-'.\Illuminate\Support\Str::random(6);
    // Tick marks every 10%, a longer one every 50%. 0% is on the left, 100% on the right.
    $ticks = collect(range(0, 10))->map(function (int $i) {
        $angle = deg2rad(180 - $i * 18);
        $inner = $i % 5 === 0 ? 56 : 60;

        return [
            round(100 + $inner * cos($angle), 2), round(100 - $inner * sin($angle), 2),
            round(100 + 66 * cos($angle), 2), round(100 - 66 * sin($angle), 2),
        ];
    });
@endphp

<svg {{ $attributes->class('ona-gauge') }} viewBox="0 0 200 112" role="img" aria-label="{{ $label }}">
    <defs>
        <linearGradient id="{{ $gradient }}" x1="0" x2="1" y1="0" y2="0">
            <stop offset="0" stop-color="#0d6efd" />
            <stop offset="1" stop-color="#00a8f3" />
        </linearGradient>
    </defs>
    <path d="M20 100 A80 80 0 0 1 180 100" pathLength="100" class="ona-gauge__track" />
    <path d="M20 100 A80 80 0 0 1 180 100" pathLength="100" class="ona-gauge__value"
        stroke="url(#{{ $gradient }})" stroke-dasharray="{{ $p }} 100" />
    @foreach ($ticks as [$x1, $y1, $x2, $y2])
        <line x1="{{ $x1 }}" y1="{{ $y1 }}" x2="{{ $x2 }}" y2="{{ $y2 }}" class="ona-gauge__tick" />
    @endforeach
    <g class="ona-gauge__needle" style="transform: rotate({{ -90 + $p * 1.8 }}deg)">
        <line x1="100" y1="100" x2="100" y2="44" />
    </g>
    <circle cx="100" cy="100" r="7" class="ona-gauge__hub" />
</svg>
