{{--
    Set a temporary password for a user.
    With $user: fixed to that user (user page).
    Without: shared by every row of the user list; admin.js fills it
    from the clicked button's data-reset-password attribute.
--}}
@php($fixed = isset($user))
<x-modal id="reset-password" title="Reset password">
    <form method="POST" id="reset-password-form" novalidate data-reset-form
        action="{{ $fixed ? route('admin.users.password', $user->id) : old('_reset_action', '#') }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="_modal" value="reset-password">
        <input type="hidden" name="_reset_action" value="{{ $fixed ? '' : old('_reset_action') }}" data-reset-field="action">
        <input type="hidden" name="_reset_name" value="{{ $fixed ? $user->name : old('_reset_name') }}" data-reset-field="name-input">

        <div class="rounded border bg-light p-3 mb-3 small d-flex align-items-center gap-2">
            <i class="bi bi-person-circle fs-5 text-secondary"></i>
            <div>
                <div class="fw-semibold" data-reset-field="name">{{ $fixed ? $user->name : old('_reset_name', '—') }}</div>
                <div class="text-secondary" data-reset-field="username">{{ $fixed ? '@'.$user->username : '' }}</div>
            </div>
        </div>

        <div class="mb-3">
            <label for="reset-password-value" class="form-label">Temporary password<span class="text-danger">*</span></label>
            <div class="input-group">
                <input type="password" id="reset-password-value" name="password" autocomplete="new-password" required
                    minlength="{{ \App\Services\Admin\UserService::MIN_PASSWORD_LENGTH }}"
                    @class(['form-control', 'is-invalid' => $errors->has('password') && old('_modal') === 'reset-password'])>
                <button type="button" class="btn btn-outline-secondary" data-password-toggle="#reset-password-value" aria-label="Show password">Show</button>
                <button type="button" class="btn btn-outline-secondary" data-password-generate="#reset-password-value" data-password-confirm="#reset-password-confirm">
                    <i class="bi bi-magic"></i> Generate
                </button>
                @if (old('_modal') === 'reset-password')
                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                @endif
            </div>
            <div class="form-text">At least {{ \App\Services\Admin\UserService::MIN_PASSWORD_LENGTH }} characters.</div>
        </div>
        <x-form.input name="password_confirmation" id="reset-password-confirm" label="Type it again" type="password" autocomplete="new-password" required />

        <div class="form-check mb-3">
            <input type="hidden" name="must_change_password" value="0">
            <input class="form-check-input" type="checkbox" name="must_change_password" value="1" id="reset-must-change" @checked(old('must_change_password', '1') === '1')>
            <label class="form-check-label" for="reset-must-change">Ask them to choose a new password at their next sign-in</label>
        </div>

        <div class="alert alert-info small py-2 mb-0">
            <i class="bi bi-info-circle"></i> Give the password to the user in person. A locked account is unlocked when its password is reset.
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" form="reset-password-form" class="btn btn-primary"><i class="bi bi-key"></i> Set password</button>
    </x-slot:footer>
</x-modal>
