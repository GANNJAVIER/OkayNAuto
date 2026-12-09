{{--
    Unlock / deactivate / reactivate buttons that open the confirmation dialog.
    Needs $user and $class; $unlockOnly renders just the Unlock button (page header).
--}}
@php
    $status = $user->status;
    $unlockOnly ??= false;
@endphp

@if ($status === \App\Enums\UserStatus::Locked)
    <button type="button" class="{{ $class }}"
        data-confirm-action="{{ route('admin.users.unlock', $user->id) }}" data-confirm-method="POST"
        data-confirm-title="Unlock {{ $user->name }}?"
        data-confirm-message="The account was locked after {{ $user->failed_attempts }} failed sign-ins. Unlock it only if you know it was {{ $user->name }} who mistyped the password. They will sign in with their current password; reset it instead if they forgot it."
        data-confirm-button="Unlock account" data-confirm-variant="warning">
        <i class="bi bi-unlock me-2"></i>Unlock account
    </button>
@endif

@if ($unlockOnly)
    {{-- header button: nothing else --}}
@elseif ($status === \App\Enums\UserStatus::Inactive)
    <button type="button" class="{{ $class }}"
        data-confirm-action="{{ route('admin.users.status', $user->id) }}" data-confirm-method="PATCH"
        data-confirm-title="Reactivate {{ $user->name }}?"
        data-confirm-message="{{ $user->name }} will be able to sign in again as {{ $user->role->label() }} with their old password. Reset the password afterwards if they no longer remember it."
        data-confirm-button="Reactivate" data-confirm-variant="success">
        <i class="bi bi-arrow-counterclockwise me-2"></i>Reactivate
    </button>
@elseif ($user->is_current)
    <span class="{{ $class }} text-secondary disabled" aria-disabled="true" title="You cannot deactivate your own account">
        <i class="bi bi-slash-circle me-2"></i>Deactivate
    </span>
@else
    <button type="button" class="{{ $class }} text-danger"
        data-confirm-action="{{ route('admin.users.status', $user->id) }}" data-confirm-method="PATCH"
        data-confirm-title="Deactivate {{ $user->name }}?"
        data-confirm-message="{{ $user->name }} ({{ '@'.$user->username }}) will be signed out and can no longer sign in. Their sales, payments and audit trail entries are kept, and the account can be reactivated later."
        data-confirm-button="Deactivate" data-confirm-variant="danger" data-confirm-reason>
        <i class="bi bi-slash-circle me-2"></i>Deactivate
    </button>
@endif
