{{--
    Badge for any status enum exposing label() and color(),
    or a plain label + variant: <x-status-badge label="Approved" variant="success" />
--}}
@props(['status' => null, 'label' => null, 'variant' => 'secondary'])

@php
    $text = $status?->label() ?? $label;
    $color = $status && method_exists($status, 'color') ? $status->color() : $variant;
@endphp

<span {{ $attributes->class("badge rounded-pill text-bg-{$color}") }}>{{ $text }}</span>
