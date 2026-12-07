{{-- <x-money :amount="$sale->total" /> renders ₱1,234.00 --}}
@props(['amount'])
<span {{ $attributes->class('ona-tabular') }}>{{ \App\Support\Format::money($amount) }}</span>
