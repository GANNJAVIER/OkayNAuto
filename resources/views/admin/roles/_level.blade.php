{{-- One permission level with its icon. Needs $level (PermissionLevel). --}}
<span @class([
    'text-nowrap small',
    'text-success' => $level === \App\Enums\PermissionLevel::Allowed,
    'text-warning-emphasis' => $level === \App\Enums\PermissionLevel::Approval,
    'text-secondary' => $level === \App\Enums\PermissionLevel::None,
])><i class="bi bi-{{ $level->icon() }}"></i> {{ $level->label() }}</span>
