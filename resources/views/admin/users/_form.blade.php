{{--
    User form, shared by create and edit. $user is null on create.
    $roleLocked (edit only): the role cannot be changed (own account, or the only active owner).
    The role cards and the "what this role can do" panel are switched by resources/js/pages/admin.js.
--}}
@php
    $roleLocked ??= false;
    $currentRole = (string) old('role', $user?->role->value ?? \App\Enums\Role::Cashier->value);
@endphp

<div class="row g-3">
    <div class="col-xl-8">
        <x-card title="Account" class="mb-3">
            <div class="row">
                <div class="col-md-7">
                    <x-form.input name="name" label="Full name" :value="$user?->name" required maxlength="80" placeholder="e.g. Maricel Dela Cruz" data-user-name />
                </div>
                <div class="col-md-5">
                    <x-form.input name="username" label="Username" :value="$user?->username" required maxlength="30" prepend="@"
                        autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="maricel"
                        help="Used to sign in. Lowercase letters, numbers, dot or underscore." data-user-username />
                </div>
                <div class="col-md-6">
                    <x-form.input name="phone" label="Mobile number" type="tel" :value="$user?->phone" placeholder="09175550142" help="Optional. Digits only." data-input="phone" inputmode="tel" maxlength="16" />
                </div>
                <div class="col-md-6">
                    <x-form.input name="email" label="Email" type="email" :value="$user?->email" placeholder="Optional" />
                </div>
                <div class="col-12">
                    <x-form.textarea name="notes" label="Notes" rows="2" :value="$user?->notes" placeholder="Shift, position, start date…" />
                </div>
            </div>
        </x-card>

        <x-card title="Role" class="mb-3">
            @if ($roleLocked)
                <div class="alert alert-secondary small d-flex gap-2 py-2">
                    <i class="bi bi-lock"></i>
                    <div>
                        {{ $user->is_current ? 'You cannot change the role of your own account.' : $user->name.' is the only active owner, so the role cannot be changed.' }}
                    </div>
                </div>
                <input type="hidden" name="role" value="{{ $user->role->value }}">
            @endif

            <div class="row g-2" role="radiogroup" aria-label="Role" data-role-picker>
                @foreach (\App\Enums\Role::cases() as $role)
                    <div class="col-md-4">
                        <input type="radio" class="btn-check" name="role" id="role-{{ $role->value }}" value="{{ $role->value }}" autocomplete="off"
                            @checked($currentRole === $role->value) @disabled($roleLocked)>
                        <label for="role-{{ $role->value }}" @class(['btn btn-outline-primary text-start w-100 h-100 p-3', 'border-danger' => $errors->has('role')])>
                            <span class="d-flex align-items-center gap-2 fw-semibold mb-1"><i class="bi bi-{{ $role->icon() }}"></i> {{ $role->label() }}</span>
                            <span class="d-block small fw-normal">{{ $role->description() }}</span>
                        </label>
                    </div>
                @endforeach
            </div>
            @error('role')<div class="small text-danger mt-2">{{ $message }}</div>@enderror
        </x-card>

        @unless ($user)
            <x-card title="Temporary password">
                <p class="small text-secondary">Give this password to the user in person. They will be asked to choose their own at their first sign-in.</p>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label for="password" class="form-label">Temporary password<span class="text-danger">*</span></label>
                        <div class="input-group">
                            <input type="password" id="password" name="password" autocomplete="new-password" required
                                minlength="{{ \App\Services\Admin\UserService::MIN_PASSWORD_LENGTH }}"
                                @class(['form-control', 'is-invalid' => $errors->has('password')])>
                            <button type="button" class="btn btn-outline-secondary" data-password-toggle="#password" aria-label="Show password">Show</button>
                            <button type="button" class="btn btn-outline-secondary" data-password-generate="#password" data-password-confirm="#password_confirmation" aria-label="Generate a password">
                                <i class="bi bi-magic"></i>
                            </button>
                            @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="form-text">At least {{ \App\Services\Admin\UserService::MIN_PASSWORD_LENGTH }} characters.</div>
                    </div>
                    <div class="col-md-6">
                        <x-form.input name="password_confirmation" label="Type it again" type="password" autocomplete="new-password" required />
                    </div>
                </div>
                <div class="form-check">
                    <input type="hidden" name="must_change_password" value="0">
                    <input class="form-check-input" type="checkbox" name="must_change_password" value="1" id="must_change_password" @checked(old('must_change_password', '1') === '1')>
                    <label class="form-check-label" for="must_change_password">Ask them to choose a new password at first sign-in</label>
                </div>
            </x-card>
        @endunless
    </div>

    <div class="col-xl-4">
        <x-card title="What this role can do" flush class="mb-3">
            @foreach (\App\Enums\Role::cases() as $role)
                <div data-role-permissions="{{ $role->value }}" @if ($currentRole !== $role->value) hidden @endif>
                    @include('admin.users._permissions', ['permissions' => $permissions, 'role' => $role])
                </div>
            @endforeach
        </x-card>

        <div class="d-grid gap-2">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> {{ $user ? 'Save changes' : 'Create account' }}</button>
            <a href="{{ $user ? route('admin.users.show', $user->id) : route('admin.users.index') }}" class="btn btn-light">Cancel</a>
        </div>
    </div>
</div>
