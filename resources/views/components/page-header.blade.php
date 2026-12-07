{{--
    Page title with optional breadcrumbs and action buttons.
    <x-page-header title="Products" subtitle="…" :breadcrumbs="['Inventory' => null, 'Products' => null]">
        <a class="btn btn-primary" href="…">Add product</a>
    </x-page-header>
--}}
@props(['title', 'subtitle' => null, 'breadcrumbs' => []])

<div class="ona-page-header">
    <div>
        @if ($breadcrumbs)
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb">
                    @foreach ($breadcrumbs as $label => $url)
                        <li class="breadcrumb-item {{ $loop->last ? 'active' : '' }}">
                            @if ($url && ! $loop->last)<a href="{{ $url }}">{{ $label }}</a>@else{{ $label }}@endif
                        </li>
                    @endforeach
                </ol>
            </nav>
        @endif
        <h1>{{ $title }}</h1>
        @if ($subtitle)
            <p class="text-secondary mb-0 mt-1">{{ $subtitle }}</p>
        @endif
    </div>

    @if ($slot->isNotEmpty())
        <div class="d-flex flex-wrap gap-2">{{ $slot }}</div>
    @endif
</div>
