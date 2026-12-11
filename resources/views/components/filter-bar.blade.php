{{--
    GET filter form for list pages. Extra filters go in the slot.
    <x-filter-bar dates><select name="status" class="form-select form-select-sm">…</select></x-filter-bar>
--}}
@props(['search' => true, 'dates' => false, 'placeholder' => 'Search…'])

<form method="GET" class="ona-filter-bar">
    @if ($search)
        <div class="input-group input-group-sm" style="max-width: 280px">
            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
            <input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="{{ $placeholder }}"
                aria-label="Search this list">
        </div>
    @endif

    @if ($dates)
        <input type="date" name="from" value="{{ request('from') }}" class="form-control form-control-sm w-auto" aria-label="From date">
        <span class="text-secondary small">to</span>
        <input type="date" name="to" value="{{ request('to') }}" class="form-control form-control-sm w-auto" aria-label="To date">
    @endif

    {{ $slot }}

    <button class="btn btn-sm btn-outline-secondary">Filter</button>
</form>
