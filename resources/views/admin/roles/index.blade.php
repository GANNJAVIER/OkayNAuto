@extends('layouts.app')

@section('title', 'Roles & permissions')

@section('content')
    <x-page-header title="Roles &amp; permissions" subtitle="Draft access matrix. Detailed permissions are still to be finalized with the client."
        :breadcrumbs="['Administration' => null, 'Roles & permissions' => null]" />

    <div class="row g-3 mb-3">
        @foreach ($roles as $role)
            <div class="col-md-4">
                <x-card class="h-100">
                    <h2 class="h6 fw-semibold">{{ $role->label() }}</h2>
                    <p class="small text-secondary mb-0">{{ $role->description() }}</p>
                </x-card>
            </div>
        @endforeach
    </div>

    <x-card title="Permission matrix" flush>
        <x-data-table>
            <x-slot:head>
                <th>Permission</th>
                @foreach ($roles as $role)<th class="text-center">{{ $role->label() }}</th>@endforeach
            </x-slot:head>
            @foreach ($matrix as $permission => $allowed)
                <tr>
                    <td>{{ $permission }}</td>
                    @foreach ($roles as $role)
                        <td class="text-center">
                            @if ($allowed[$role->value])
                                <i class="bi bi-check-circle-fill text-success" aria-label="Allowed"></i>
                            @else
                                <i class="bi bi-dash-circle text-secondary" aria-label="Not allowed"></i>
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection
