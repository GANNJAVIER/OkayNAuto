{{-- What $role can do, grouped by area. Needs $permissions (RoleService::permissions()) and $role. --}}
<ul class="list-group list-group-flush small">
    @foreach ($permissions->groupBy('area') as $area => $rows)
        <li class="list-group-item bg-light fw-semibold text-uppercase text-secondary py-1" style="font-size: .7rem; letter-spacing: .04em">{{ $area }}</li>
        @foreach ($rows as $permission)
            @php($level = $permission->levels->{$role->value})
            <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                <span @class(['text-secondary' => $level === \App\Enums\PermissionLevel::None])>{{ $permission->action }}</span>
                <span @class(['text-nowrap', 'text-success' => $level === \App\Enums\PermissionLevel::Allowed, 'text-warning-emphasis' => $level === \App\Enums\PermissionLevel::Approval, 'text-secondary' => $level === \App\Enums\PermissionLevel::None])>
                    <i class="bi bi-{{ $level->icon() }}"></i> {{ $level->label() }}
                </span>
            </li>
        @endforeach
    @endforeach
</ul>
