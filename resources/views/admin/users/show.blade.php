@extends('layouts.app')

@section('title', $user->name)

@php
    $locked = $user->status === \App\Enums\UserStatus::Locked;
    $inactive = $user->status === \App\Enums\UserStatus::Inactive;
@endphp

@section('content')
    <x-page-header :title="$user->name" :breadcrumbs="['Administration' => null, 'Users' => route('admin.users.index'), $user->name => null]">
        <a href="{{ route('admin.users.edit', $user->id) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil"></i> Edit</a>
        @unless ($inactive)
            <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#reset-password"><i class="bi bi-key"></i> Reset password</button>
        @endunless
        @if ($locked)
            @include('admin.users._status-action', ['user' => $user, 'class' => 'btn btn-primary', 'unlockOnly' => true])
        @endif
        <div class="dropdown">
            <button class="btn btn-light" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions"><i class="bi bi-three-dots-vertical"></i></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><a class="dropdown-item" href="{{ route('admin.audit-logs.index', ['user' => $user->id]) }}"><i class="bi bi-journal-text me-2"></i>Full audit trail</a></li>
                <li><button type="button" class="dropdown-item" onclick="window.print()"><i class="bi bi-printer me-2"></i>Print</button></li>
                <li><hr class="dropdown-divider"></li>
                <li>@include('admin.users._status-action', ['user' => $user, 'class' => 'dropdown-item'])</li>
            </ul>
        </div>
    </x-page-header>

    @if ($user->is_current)
        <div class="alert alert-primary d-flex align-items-center gap-2">
            <i class="bi bi-person-check"></i>
            <div>This is <strong>your account</strong>. You can edit your details, but not change your own role or deactivate yourself.</div>
        </div>
    @endif

    @if ($locked)
        <div class="alert alert-warning d-flex align-items-center gap-2">
            <i class="bi bi-lock"></i>
            <div>
                <strong>Locked since @date($user->locked_at, 'M d, Y g:i A')</strong> after {{ $user->failed_attempts }} failed sign-ins in a row.
                {{ $user->name }} cannot sign in until you unlock the account or reset the password.
                <a href="#sign-ins" class="alert-link" data-show-tab="sign-ins">See sign-in attempts</a>
            </div>
        </div>
    @endif

    @if ($inactive)
        <div class="alert alert-secondary d-flex align-items-center gap-2">
            <i class="bi bi-slash-circle"></i>
            <div>
                This account is <strong>inactive</strong> since @date($user->deactivated_at) (by {{ $user->deactivated_by }}).
                Reason: {{ $user->deactivation_reason }} Their records are kept, but they cannot sign in.
            </div>
        </div>
    @endif

    @if ($user->must_change_password && ! $inactive)
        <div class="alert alert-info d-flex align-items-center gap-2">
            <i class="bi bi-key"></i>
            <div>{{ $user->name }} is still on a <strong>temporary password</strong> and will be asked to choose a new one at {{ $user->last_login_at ? 'the next' : 'their first' }} sign-in.</div>
        </div>
    @endif

    <div class="row g-3">
        {{-- Details panel --}}
        <div class="col-lg-4">
            <x-card class="mb-3">
                <div class="d-flex align-items-center gap-3 mb-3">
                    <span class="ona-avatar flex-shrink-0" style="width: 3rem; height: 3rem; font-size: 1.1rem">{{ $user->initials }}</span>
                    <div>
                        <div class="fw-semibold">{{ $user->name }}</div>
                        <div class="small text-secondary">{{ '@'.$user->username }}</div>
                    </div>
                    <x-status-badge :status="$user->status" class="ms-auto" />
                </div>

                <dl class="row small mb-0">
                    <dt class="col-5 text-secondary fw-normal">Role</dt>
                    <dd class="col-7"><x-status-badge :status="$user->role" class="border" /></dd>
                    <dt class="col-5 text-secondary fw-normal">Mobile</dt>
                    <dd class="col-7">@if ($user->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $user->phone) }}">{{ $user->phone }}</a>@else<span class="text-secondary">—</span>@endif</dd>
                    <dt class="col-5 text-secondary fw-normal">Email</dt>
                    <dd class="col-7 text-break">@if ($user->email)<a href="mailto:{{ $user->email }}">{{ $user->email }}</a>@else<span class="text-secondary">—</span>@endif</dd>
                    <dt class="col-5 text-secondary fw-normal">Last sign-in</dt>
                    <dd class="col-7">
                        @if ($user->last_login_at)
                            @date($user->last_login_at, 'M d, Y g:i A')<div class="text-secondary">{{ $user->last_login_device }}</div>
                        @else
                            <span class="text-secondary fst-italic">Never</span>
                        @endif
                    </dd>
                    <dt class="col-5 text-secondary fw-normal">Password changed</dt>
                    <dd class="col-7">{{ $user->password_changed_at ? \App\Support\Format::date($user->password_changed_at) : 'Not yet (temporary)' }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Account created</dt>
                    <dd class="col-7">@date($user->created_at)<div class="text-secondary">by {{ $user->created_by }}</div></dd>
                    @if ($user->notes)
                        <dt class="col-12 text-secondary fw-normal">Notes</dt>
                        <dd class="col-12 mb-0">{{ $user->notes }}</dd>
                    @endif
                </dl>
            </x-card>

            <x-card title="Role description">
                <div class="d-flex gap-2 small">
                    <i class="bi bi-{{ $user->role->icon() }} text-primary"></i>
                    <div>
                        <div class="fw-semibold">{{ $user->role->label() }}</div>
                        <div class="text-secondary">{{ $user->role->description() }}</div>
                    </div>
                </div>
                @if ($isLastOwner)
                    <p class="small text-secondary mt-2 mb-0"><i class="bi bi-info-circle"></i> The only active owner. Their role cannot be changed.</p>
                @endif
            </x-card>
        </div>

        <div class="col-lg-8">
            <div class="row g-3 mb-3">
                <div class="col-sm-4">
                    <x-stat-card label="Recorded this month" :value="$user->transactions_month" icon="receipt" variant="primary" hint="Sales, payments and changes" />
                </div>
                <div class="col-sm-4">
                    <x-stat-card label="Sign-ins" :value="$user->sign_ins_30d" icon="box-arrow-in-right" variant="success" hint="Last 30 days" />
                </div>
                <div class="col-sm-4">
                    <x-stat-card label="Failed sign-ins" :value="$user->failed_7d" icon="shield-exclamation" :variant="$user->failed_7d ? 'danger' : 'secondary'" hint="Last 7 days" />
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" role="tablist" data-hash-tabs>
                        @foreach ([
                            'activity' => ['Activity', $user->activity->count()],
                            'sign-ins' => ['Sign-in history', $user->sign_ins->count()],
                            'access' => ['Access', null],
                        ] as $tab => [$label, $count])
                            <li class="nav-item" role="presentation">
                                <button @class(['nav-link', 'active' => $loop->first]) id="tab-{{ $tab }}" data-bs-toggle="tab" data-bs-target="#pane-{{ $tab }}"
                                    type="button" role="tab" aria-controls="pane-{{ $tab }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                                    {{ $label }} @if ($count !== null)<span class="badge text-bg-light border ms-1">{{ $count }}</span>@endif
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="tab-content">
                    {{-- Activity (from the audit trail) --}}
                    <div class="tab-pane fade show active" id="pane-activity" role="tabpanel" aria-labelledby="tab-activity" tabindex="0">
                        <x-data-table>
                            <x-slot:head>
                                <th>Date</th>
                                <th>Activity</th>
                                <th>Reference</th>
                                <th class="ona-num">Amount</th>
                                <th>Status</th>
                            </x-slot:head>
                            @forelse ($user->activity as $entry)
                                <tr>
                                    <td class="text-nowrap small">@date($entry->at, 'M d, Y')<div class="text-secondary">@date($entry->at, 'g:i A')</div></td>
                                    <td>{{ $entry->action }}<div class="small text-secondary">{{ $entry->module }}</div></td>
                                    <td class="fw-semibold text-nowrap">{{ $entry->reference }}</td>
                                    <td class="ona-num">
                                        @if ($entry->amount === null)
                                            <span class="text-secondary">—</span>
                                        @elseif ($entry->amount < 0)
                                            <span class="text-danger">−@money(abs($entry->amount))</span>
                                        @else
                                            @money($entry->amount)
                                        @endif
                                    </td>
                                    <td><x-status-badge :label="$entry->status" :variant="$entry->variant" /></td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5">
                                        <x-empty-state icon="journal" title="No activity yet">
                                            Sales, payments and changes {{ $user->name }} records will be listed here.
                                        </x-empty-state>
                                    </td>
                                </tr>
                            @endforelse
                        </x-data-table>
                        @if ($user->activity->isNotEmpty())
                            <div class="px-3 py-2 border-top small">
                                <a href="{{ route('admin.audit-logs.index', ['user' => $user->id]) }}">Open the full audit trail <i class="bi bi-arrow-right"></i></a>
                            </div>
                        @endif
                    </div>

                    {{-- Sign-in history --}}
                    <div class="tab-pane fade" id="pane-sign-ins" role="tabpanel" aria-labelledby="tab-sign-ins" tabindex="0">
                        <x-data-table>
                            <x-slot:head>
                                <th>Date</th>
                                <th>Result</th>
                                <th>Computer</th>
                                <th>IP address</th>
                            </x-slot:head>
                            @forelse ($user->sign_ins as $attempt)
                                <tr>
                                    <td class="text-nowrap">@date($attempt->at, 'M d, Y g:i A')</td>
                                    <td><x-status-badge :status="$attempt->result" /></td>
                                    <td>{{ $attempt->device }}</td>
                                    <td class="ona-tabular small text-secondary">{{ $attempt->ip }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4">
                                        <x-empty-state icon="box-arrow-in-right" title="Never signed in">
                                            Sign-in attempts will be listed here, including wrong passwords.
                                        </x-empty-state>
                                    </td>
                                </tr>
                            @endforelse
                        </x-data-table>
                        <div class="px-3 py-2 border-top small text-secondary">
                            An account is locked after {{ \App\Services\Admin\UserService::MAX_FAILED_ATTEMPTS }} wrong passwords in a row.
                        </div>
                    </div>

                    {{-- Access --}}
                    <div class="tab-pane fade" id="pane-access" role="tabpanel" aria-labelledby="tab-access" tabindex="0">
                        <div class="d-flex justify-content-between align-items-center gap-2 px-3 py-2 border-bottom">
                            <span class="small text-secondary">What a <strong>{{ $user->role->label() }}</strong> can do. Change it by editing the user's role.</span>
                            <a href="{{ route('admin.roles.index') }}" class="small text-nowrap">Roles &amp; permissions</a>
                        </div>
                        @include('admin.users._permissions', ['permissions' => $permissions, 'role' => $user->role])
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
@endsection

@push('modals')
    @include('admin._confirm-modal')
    @unless ($inactive)
        @include('admin.users._password-modal', ['user' => $user])
    @endunless
@endpush

@push('scripts')
    @vite('resources/js/pages/admin.js')
@endpush
