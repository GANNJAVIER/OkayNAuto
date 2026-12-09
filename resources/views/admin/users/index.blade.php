@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <x-page-header title="Users" subtitle="Staff accounts, roles and sign-in access. Accounts are deactivated, never deleted."
        :breadcrumbs="['Administration' => null, 'Users' => null]">
        @include('admin._preview-states')
        <a href="{{ route('admin.roles.index') }}" class="btn btn-outline-secondary"><i class="bi bi-shield-check"></i> Roles &amp; permissions</a>
        <a href="{{ route('admin.users.create') }}" class="btn btn-primary"><i class="bi bi-person-plus"></i> Add user</a>
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Active users" :value="$stats['active']" icon="people" variant="primary"
                :hint="$stats['by_role']->map(fn ($count, $role) => $count.' '.\Illuminate\Support\Str::before($role, ' /'))->implode(' · ')" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Locked" :value="$stats['locked']" icon="lock" :variant="$stats['locked'] ? 'danger' : 'secondary'" hint="Too many failed sign-ins" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Must change password" :value="$stats['must_change']" icon="key" variant="warning" hint="Still on a temporary password" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Inactive" :value="$stats['inactive']" icon="person-slash" variant="secondary" hint="Cannot sign in; history kept" />
        </div>
    </div>

    @if ($loadError)
        @include('suppliers._load-error', ['what' => 'users'])
    @else
        @foreach ($locked as $lockedUser)
            <div class="alert alert-warning d-flex align-items-center gap-2">
                <i class="bi bi-lock"></i>
                <div>
                    <strong>{{ $lockedUser->name }}</strong>'s account was locked on @date($lockedUser->locked_at, 'M d, g:i A')
                    after {{ $lockedUser->failed_attempts }} failed sign-ins.
                    <a href="{{ route('admin.users.show', $lockedUser->id) }}#sign-ins" class="alert-link">Review sign-ins</a>
                </div>
            </div>
        @endforeach

        <x-card flush>
            <div class="px-3 py-2 border-bottom d-print-none">
                <x-filter-bar placeholder="Name, username or phone…">
                    <select name="role" class="form-select form-select-sm w-auto" aria-label="Role">
                        <option value="">All roles</option>
                        @foreach (\App\Enums\Role::options() as $value => $label)
                            <option value="{{ $value }}" @selected(request('role') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <select name="status" class="form-select form-select-sm w-auto" aria-label="Status">
                        <option value="">All statuses</option>
                        @foreach (\App\Enums\UserStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected(request('status') === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                    @if ($filtered)
                        <a href="{{ route('admin.users.index') }}" class="btn btn-sm btn-link">Clear</a>
                    @endif
                </x-filter-bar>
            </div>

            <x-data-table>
                <x-slot:head>
                    <th>User</th>
                    <th>Role</th>
                    <th>Phone</th>
                    <th>Last sign-in</th>
                    <th>Status</th>
                    <th class="text-end position-relative"><span class="visually-hidden">Actions</span></th>
                </x-slot:head>

                @forelse ($users as $user)
                    <tr @class(['text-secondary' => $user->status === \App\Enums\UserStatus::Inactive])>
                        <td>
                            <div class="d-flex align-items-center gap-2">
                                <span class="ona-avatar flex-shrink-0">{{ $user->initials }}</span>
                                <div>
                                    <a href="{{ route('admin.users.show', $user->id) }}" class="fw-semibold">{{ $user->name }}</a>
                                    @if ($user->is_current)<x-status-badge label="You" variant="primary" class="ms-1" />@endif
                                    <div class="small text-secondary">{{ '@'.$user->username }}</div>
                                </div>
                            </div>
                        </td>
                        <td><x-status-badge :status="$user->role" class="border" /></td>
                        <td class="text-nowrap">{{ $user->phone ?: '—' }}</td>
                        <td class="text-nowrap">
                            @if ($user->last_login_at)
                                @date($user->last_login_at, 'M d, Y g:i A')
                                <div class="small text-secondary">{{ $user->last_login_device }}</div>
                            @else
                                <span class="small text-secondary fst-italic">Never signed in</span>
                            @endif
                            @if ($user->must_change_password)
                                <div class="small text-warning-emphasis"><i class="bi bi-key"></i> Temporary password</div>
                            @endif
                        </td>
                        <td>
                            <x-status-badge :status="$user->status" />
                            @if ($user->status === \App\Enums\UserStatus::Locked)
                                <div class="small text-danger">{{ $user->failed_attempts }} failed sign-ins</div>
                            @elseif ($user->status === \App\Enums\UserStatus::Inactive)
                                <div class="small">Since @date($user->deactivated_at)</div>
                            @endif
                        </td>
                        <td class="text-end">
                            <div class="dropdown">
                                <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions for {{ $user->name }}">
                                    <i class="bi bi-three-dots"></i>
                                </button>
                                <ul class="dropdown-menu dropdown-menu-end">
                                    <li><a class="dropdown-item" href="{{ route('admin.users.show', $user->id) }}"><i class="bi bi-eye me-2"></i>View details</a></li>
                                    <li><a class="dropdown-item" href="{{ route('admin.users.edit', $user->id) }}"><i class="bi bi-pencil me-2"></i>Edit</a></li>
                                    @unless ($user->status === \App\Enums\UserStatus::Inactive)
                                        <li>
                                            <button type="button" class="dropdown-item"
                                                data-reset-password="{{ json_encode(['action' => route('admin.users.password', $user->id), 'name' => $user->name, 'username' => '@'.$user->username]) }}">
                                                <i class="bi bi-key me-2"></i>Reset password
                                            </button>
                                        </li>
                                    @endunless
                                    <li><hr class="dropdown-divider"></li>
                                    <li>@include('admin.users._status-action', ['user' => $user, 'class' => 'dropdown-item'])</li>
                                </ul>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6">
                            @if ($filtered)
                                <x-empty-state icon="search" title="No users match your filters">
                                    Try another name or <a href="{{ route('admin.users.index') }}">clear the filters</a>.
                                </x-empty-state>
                            @else
                                <x-empty-state icon="people" title="No user accounts yet">
                                    Add an account for each staff member so their sales and changes are recorded under their name.
                                    <div class="mt-3"><a href="{{ route('admin.users.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-person-plus"></i> Add user</a></div>
                                </x-empty-state>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </x-data-table>

            @if ($users->isNotEmpty())
                <x-slot:footer>
                    <span class="small text-secondary">Showing {{ $users->count() }} {{ \Illuminate\Support\Str::plural('user', $users->count()) }}</span>
                </x-slot:footer>
            @endif
        </x-card>
    @endif

    <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
@endsection

@push('modals')
    @include('admin._confirm-modal')
    @include('admin.users._password-modal')
@endpush

@push('scripts')
    @vite('resources/js/pages/admin.js')
@endpush
