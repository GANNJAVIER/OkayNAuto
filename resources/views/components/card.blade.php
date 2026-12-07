{{--
    <x-card title="Recent sales" flush>
        <x-slot:actions><a href="…">View all</a></x-slot:actions>
        …content…
        <x-slot:footer>…</x-slot:footer>
    </x-card>
    "flush" removes body padding (for tables and list groups).
--}}
@props(['title' => null, 'flush' => false])

<div {{ $attributes->class('card') }}>
    @if ($title || isset($actions))
        <div class="card-header">
            @if ($title)<h2 class="card-title">{{ $title }}</h2>@endif
            @isset($actions)<div class="d-flex gap-2 align-items-center">{{ $actions }}</div>@endisset
        </div>
    @endif

    <div @class(['card-body' => ! $flush])>
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="card-footer bg-white">{{ $footer }}</div>
    @endisset
</div>
