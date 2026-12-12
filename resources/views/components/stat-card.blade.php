{{-- <x-stat-card label="Today's sales" value="₱6,590.00" icon="cash-stack" variant="success" hint="6 transactions" /> --}}
@props(['label', 'value', 'icon' => 'circle', 'variant' => 'primary', 'hint' => null])

<div {{ $attributes->class('card h-100') }}>
    <div class="card-body ona-stat ona-stat--tile">
        <div class="ona-stat__head">
            <span class="ona-stat__icon ona-stat__icon--solid ona-stat__icon--{{ $variant }}" aria-hidden="true"><i class="bi bi-{{ $icon }}"></i></span>
            <span class="ona-stat__label">{{ $label }}</span>
        </div>
        <div class="ona-stat__value">{{ $value }}</div>
        @if ($hint)<div class="small text-secondary">{{ $hint }}</div>@endif
    </div>
</div>
