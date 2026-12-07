{{--
    Responsive table wrapper with consistent styling.
    <x-data-table>
        <x-slot:head><th>Name</th><th class="ona-num">Price</th></x-slot:head>
        <tr>…</tr>
    </x-data-table>
--}}
@props(['striped' => false])

<div class="table-responsive">
    <table {{ $attributes->class(['table ona-table table-hover', 'table-striped' => $striped]) }}>
        @isset($head)
            <thead><tr>{{ $head }}</tr></thead>
        @endisset
        <tbody>
            {{ $slot }}
        </tbody>
        @isset($foot)
            <tfoot>{{ $foot }}</tfoot>
        @endisset
    </table>
</div>
