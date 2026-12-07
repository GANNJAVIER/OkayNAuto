@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <x-page-header title="Users" subtitle="User accounts for the owner and family members."
        :breadcrumbs="['Administration' => null, 'Users' => null]">
        <a href="{{ route('admin.users.create') }}" class="btn btn-primary"><i class="bi bi-person-plus me-1"></i>Add user</a>
    </x-page-header>

    <x-card flush>
        <x-data-table>
            <x-slot:head><th>Name</th><th>Username</th><th>Role</th><th>Last login</th><th>Status</th></x-slot:head>
            @foreach ($users as $user)
                <tr>
                    <td class="fw-semibold">{{ $user->name }}</td>
                    <td>{{ $user->username }}</td>
                    <td>{{ $user->role->label() }}</td>
                    <td>@date($user->last_login, 'M d, Y g:i A')</td>
                    <td><x-status-badge :label="$user->active ? 'Active' : 'Disabled'" :variant="$user->active ? 'success' : 'secondary'" /></td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection
