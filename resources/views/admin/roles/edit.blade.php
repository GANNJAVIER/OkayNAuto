@extends('layouts.app')

@section('title', 'Edit '.$role->role->label())

@php
    $levels = \App\Enums\PermissionLevel::cases();
@endphp

@section('content')
    <x-page-header :title="'Edit '.$role->role->label().' permissions'" :subtitle="$role->role->description()"
        :breadcrumbs="['Administration' => null, 'Roles & permissions' => route('admin.roles.index'), $role->role->label() => null]" />

    <form method="POST" action="{{ route('admin.roles.update', $role->role->value) }}" novalidate data-permission-editor>
        @csrf
        @method('PUT')

        <div class="row g-3">
            <div class="col-xl-8">
                <x-card flush>
                    <x-data-table>
                        <x-slot:head>
                            <th>Permission</th>
                            <th>Default</th>
                            <th class="text-end">Access</th>
                        </x-slot:head>

                        @foreach ($permissions->groupBy('area') as $area => $rows)
                            <tr class="table-light"><td colspan="3" class="fw-semibold small text-uppercase text-secondary">{{ $area }}</td></tr>
                            @foreach ($rows as $permission)
                                @php
                                    $saved = $permission->levels->{$role->role->value}->value;
                                    $current = old("permissions.{$permission->key}", $saved);
                                @endphp
                                <tr data-permission-row data-saved="{{ $saved }}">
                                    <td class="ps-4">
                                        {{ $permission->action }}
                                        @error("permissions.{$permission->key}")<div class="small text-danger">{{ $message }}</div>@enderror
                                    </td>
                                    <td>@include('admin.roles._level', ['level' => $permission->defaults->{$role->role->value}])</td>
                                    <td class="text-end">
                                        @if ($permission->locked)
                                            <input type="hidden" name="permissions[{{ $permission->key }}]" value="none">
                                            <span class="small text-secondary text-nowrap"><i class="bi bi-lock"></i> Owner only</span>
                                        @else
                                            <div class="btn-group btn-group-sm" role="group" aria-label="Access to {{ $permission->action }}">
                                                @foreach ($levels as $level)
                                                    <input type="radio" class="btn-check" name="permissions[{{ $permission->key }}]" id="perm-{{ $permission->key }}-{{ $level->value }}" value="{{ $level->value }}" autocomplete="off" @checked($current === $level->value)>
                                                    <label class="btn btn-outline-{{ $level->color() }} text-nowrap" for="perm-{{ $permission->key }}-{{ $level->value }}">{{ $level === \App\Enums\PermissionLevel::Approval ? 'Approval' : $level->label() }}</label>
                                                @endforeach
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        @endforeach
                    </x-data-table>
                </x-card>
            </div>

            <div class="col-xl-4">
                <x-card title="Users with this role" class="mb-3">
                    @forelse ($role->users as $user)
                        <a href="{{ route('admin.users.show', $user->id) }}" class="d-flex align-items-center gap-2 py-1 text-body">
                            <span class="ona-avatar flex-shrink-0">{{ $user->initials }}</span>
                            <span>{{ $user->name }}<span class="d-block small text-secondary">{{ '@'.$user->username }}</span></span>
                        </a>
                    @empty
                        <p class="small text-secondary mb-0">No active users have this role yet.</p>
                    @endforelse
                    <p class="small text-secondary mt-2 mb-0">Changes apply at each user's next sign-in.</p>
                </x-card>

                <x-card class="mb-3">
                    <div class="small mb-3" data-permission-changes aria-live="polite">No changes yet</div>
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Save permissions</button>
                        <a href="{{ route('admin.roles.index') }}" class="btn btn-light">Cancel</a>
                    </div>
                </x-card>

                <button type="button" class="btn btn-sm btn-link text-danger px-0" @disabled(! $role->changed)
                    data-confirm-action="{{ route('admin.roles.reset', $role->role->value) }}"
                    data-confirm-title="Reset {{ $role->role->label() }} to defaults?"
                    data-confirm-message="{{ $role->changed }} {{ \Illuminate\Support\Str::plural('permission', $role->changed) }} changed from the default will go back to the default level shown in the table."
                    data-confirm-button="Reset to defaults" data-confirm-variant="warning">
                    <i class="bi bi-arrow-counterclockwise"></i> Reset to defaults{{ $role->changed ? " ({$role->changed} changed)" : '' }}
                </button>
            </div>
        </div>
    </form>
@endsection

@push('modals')
    @include('admin._confirm-modal')
@endpush

@push('scripts')
    @vite('resources/js/pages/admin.js')
@endpush
