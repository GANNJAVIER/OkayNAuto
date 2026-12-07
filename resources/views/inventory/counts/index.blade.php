@extends('layouts.app')

@section('title', 'Physical counts')

@section('content')
    <x-page-header title="Physical counts" subtitle="Compare recorded stock against physical quantities."
        :breadcrumbs="['Inventory' => null, 'Physical counts' => null]">
        <a href="{{ route('inventory.counts.create') }}" class="btn btn-primary"><i class="bi bi-clipboard-check me-1"></i>New count</a>
    </x-page-header>

    <x-card flush>
        <x-data-table>
            <x-slot:head><th>Reference</th><th>Date</th><th>Scope</th><th>Counted by</th><th class="ona-num">Items</th><th class="ona-num">Variances</th><th>Status</th></x-slot:head>
            @foreach ($counts as $count)
                <tr>
                    <td class="fw-semibold">{{ $count->reference }}</td>
                    <td>@date($count->date)</td>
                    <td>{{ $count->scope }}</td>
                    <td>{{ $count->counted_by }}</td>
                    <td class="ona-num">{{ $count->items }}</td>
                    <td class="ona-num">@if ($count->variances)<span class="text-danger fw-semibold">{{ $count->variances }}</span>@else 0 @endif</td>
                    <td><x-status-badge :label="$count->status" variant="success" /></td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection
