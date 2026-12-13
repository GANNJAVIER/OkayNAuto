@extends('layouts.app')

@section('title', 'Roles & permissions')

@section('content')
    <x-page-header title="Roles & permissions" subtitle="What each role can do. Every user has one role."
        :breadcrumbs="['Administration' => null, 'Roles & permissions' => null]">
        @include('partials.preview-states', ['states' => ['error']])
        <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary"><i class="bi bi-people"></i> Users</a>
    </x-page-header>

    @if ($loadError)
        @include('partials.load-error', ['what' => 'roles and permissions'])
    @else
        <div class="row g-3 mb-4">
            @foreach ($roles as $row)
                <div class="col-lg-4">
                    <div class="card h-100">
                        <div class="card-body d-flex flex-column">
                            <div class="d-flex align-items-start gap-3 mb-2">
                                <span class="ona-stat__icon bg-primary-subtle text-primary flex-shrink-0"><i class="bi bi-{{ $row->role->icon() }}"></i></span>
                                <div class="flex-grow-1">
                                    <h2 class="h6 mb-1">{{ $row->role->label() }}</h2>
                                    <p class="small text-secondary mb-0">{{ $row->role->description() }}</p>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-3 small my-2">
                                <span class="text-success"><i class="bi bi-check-circle-fill"></i> {{ $row->allowed }} allowed</span>
                                @if ($row->approval)
                                    <span class="text-warning-emphasis"><i class="bi bi-hourglass-split"></i> {{ $row->approval }} with owner approval</span>
                                @endif
                                @if ($row->changed)
                                    <x-status-badge :label="$row->changed.' changed from default'" variant="info" />
                                @endif
                            </div>

                            <div class="small mb-3">
                                <span class="text-secondary">Users:</span>
                                @forelse ($row->users as $user)
                                    <a href="{{ route('admin.users.show', $user->id) }}">{{ $user->name }}</a>@unless ($loop->last), @endunless
                                @empty
                                    <span class="text-secondary fst-italic">nobody yet</span>
                                @endforelse
                                @if ($row->inactive_users)
                                    <span class="text-secondary">(+{{ $row->inactive_users }} inactive)</span>
                                @endif
                            </div>

                            <div class="mt-auto d-flex justify-content-between align-items-center gap-2">
                                @if ($row->editable)
                                    <span class="small text-secondary">{{ $row->updated_at ? 'Changed '.\App\Support\Format::date($row->updated_at).' by '.$row->updated_by : 'Never changed' }}</span>
                                    <a href="{{ route('admin.roles.edit', $row->role->value) }}" class="btn btn-sm btn-outline-primary text-nowrap"><i class="bi bi-pencil"></i> Edit</a>
                                @else
                                    <span class="small text-secondary"><i class="bi bi-lock"></i> Always has full access. Cannot be edited.</span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <x-card title="Permission matrix" flush>
            <x-slot:actions>
                <span class="small text-secondary d-none d-md-inline"><i class="bi bi-lock"></i> = owner only by store policy</span>
            </x-slot:actions>

            <x-data-table>
                <x-slot:head>
                    <th>Permission</th>
                    @foreach ($roles as $row)
                        <th>{{ $row->role->label() }}</th>
                    @endforeach
                </x-slot:head>

                @foreach ($permissions->groupBy('area') as $area => $rows)
                    <tr class="table-light"><td colspan="{{ 1 + $roles->count() }}" class="fw-semibold small text-uppercase text-secondary">{{ $area }}</td></tr>
                    @foreach ($rows as $permission)
                        <tr>
                            <td class="ps-4">
                                {{ $permission->action }}
                                @if ($permission->locked)<i class="bi bi-lock text-secondary ms-1" title="Owner only"></i>@endif
                            </td>
                            @foreach ($roles as $row)
                                <td>@include('admin.roles._level', ['level' => $permission->levels->{$row->role->value}])</td>
                            @endforeach
                        </tr>
                    @endforeach
                @endforeach
            </x-data-table>

            <x-slot:footer>
                <span class="small text-secondary">
                    <strong>Owner approval</strong>: the user can start the action, but it waits until the owner approves it.
                    Changes apply at once, on each user's next click.
                </span>
            </x-slot:footer>
        </x-card>
    @endif
@endsection
