@extends('layouts.app')

@section('title', 'Audit trail')

@section('content')
    <x-page-header title="Audit trail" subtitle="Who did what and when, across every module. Entries cannot be edited or deleted."
        :breadcrumbs="['Administration' => null, 'Audit trail' => null]">
        @include('admin._preview-states')
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
        <a href="{{ route('admin.audit-logs.export', request()->only(['q', 'user', 'module', 'event', 'from', 'to'])) }}" class="btn btn-outline-secondary">
            <i class="bi bi-filetype-csv"></i> Export CSV
        </a>
    </x-page-header>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Entries today" :value="$summary['today']" icon="journal-text" variant="primary" :hint="$summary['week'].' in the last 7 days'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Voids & rejections" :value="$summary['voids']" icon="x-octagon" variant="danger" hint="Last 7 days" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Approvals" :value="$summary['approvals']" icon="check2-circle" variant="success" hint="Last 7 days" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Security events" :value="$summary['security']" icon="shield-lock" variant="warning" hint="Sign-ins, lockouts, last 7 days" />
        </div>
    </div>

    @if ($loadError)
        @include('suppliers._load-error', ['what' => 'audit trail'])
    @else
        @if ($filteredUser)
            <div class="alert alert-light border d-flex align-items-center gap-2 py-2">
                <i class="bi bi-funnel"></i>
                <div>
                    Showing entries by <strong>{{ $filteredUser }}</strong>.
                    @if (is_numeric(request('user')))
                        <a href="{{ route('admin.users.show', request('user')) }}">Open their user page</a> &middot;
                    @endif
                    <a href="{{ request()->fullUrlWithQuery(['user' => null]) }}">Show everyone</a>
                </div>
            </div>
        @endif

        <x-card flush>
            <div class="px-3 py-2 border-bottom d-print-none">
                <x-filter-bar dates placeholder="Action, reference or user…">
                    <select name="user" class="form-select form-select-sm w-auto" aria-label="User">
                        <option value="">All users</option>
                        @foreach ($userOptions as $value => $name)
                            <option value="{{ $value }}" @selected((string) request('user') === (string) $value)>{{ $name }}</option>
                        @endforeach
                    </select>
                    <select name="module" class="form-select form-select-sm w-auto" aria-label="Module">
                        <option value="">All modules</option>
                        @foreach ($modules as $module)
                            <option value="{{ $module }}" @selected(request('module') === $module)>{{ $module }}</option>
                        @endforeach
                    </select>
                    <select name="event" class="form-select form-select-sm w-auto" aria-label="Event">
                        <option value="">All events</option>
                        @foreach (\App\Enums\AuditEvent::cases() as $event)
                            <option value="{{ $event->value }}" @selected(request('event') === $event->value)>{{ $event->label() }}</option>
                        @endforeach
                    </select>
                    @if ($filtered)
                        <a href="{{ route('admin.audit-logs.index') }}" class="btn btn-sm btn-link">Clear</a>
                    @endif
                </x-filter-bar>
            </div>

            <x-data-table>
                <x-slot:head>
                    <th>Time</th>
                    <th>User</th>
                    <th>Event</th>
                    <th>What happened</th>
                    <th>Reference</th>
                    <th class="text-end d-print-none position-relative"><span class="visually-hidden">Open</span></th>
                </x-slot:head>

                @forelse ($entries->groupBy(fn ($entry) => substr($entry->at, 0, 10)) as $day => $rows)
                    <tr class="table-light">
                        <td colspan="6" class="small fw-semibold">
                            @date($day, 'l, M d, Y')
                            <span class="text-secondary fw-normal ms-1">{{ $rows->count() }} {{ \Illuminate\Support\Str::plural('entry', $rows->count()) }}</span>
                        </td>
                    </tr>
                    @foreach ($rows as $entry)
                        <tr>
                            <td class="text-nowrap small">@date($entry->at, 'g:i A')</td>
                            <td class="text-nowrap">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="ona-avatar flex-shrink-0">{{ $entry->initials }}</span>
                                    <div class="lh-sm">
                                        {{ $entry->user }}
                                        <div class="small text-secondary">{{ $entry->role?->label() ?? 'Automatic' }}</div>
                                    </div>
                                </div>
                            </td>
                            <td><x-status-badge :status="$entry->event" /></td>
                            <td style="min-width: 240px">
                                <a href="{{ route('admin.audit-logs.show', $entry->id) }}" class="fw-semibold text-body">{{ $entry->action }}</a>
                                <div class="small text-secondary">{{ $entry->module }}@if ($entry->description) &middot; {{ $entry->description }}@endif</div>
                                @if ($entry->reason)<div class="small"><i class="bi bi-chat-left-quote text-secondary"></i> {{ $entry->reason }}</div>@endif
                            </td>
                            <td class="text-nowrap small fw-semibold">{{ $entry->reference ?? '—' }}</td>
                            <td class="text-end d-print-none">
                                <a href="{{ route('admin.audit-logs.show', $entry->id) }}" class="btn btn-sm btn-light" aria-label="Open entry {{ $entry->id }}"><i class="bi bi-chevron-right"></i></a>
                            </td>
                        </tr>
                    @endforeach
                @empty
                    <tr>
                        <td colspan="6">
                            @if ($filtered)
                                <x-empty-state icon="search" title="No entries match your filters">
                                    Try a wider date range or <a href="{{ route('admin.audit-logs.index') }}">clear the filters</a>.
                                </x-empty-state>
                            @else
                                <x-empty-state icon="journal" title="No audit entries yet">
                                    Sales, payments, changes and sign-ins are recorded here automatically as staff use the system.
                                </x-empty-state>
                            @endif
                        </td>
                    </tr>
                @endforelse
            </x-data-table>

            @if ($entries->isNotEmpty())
                <x-slot:footer>
                    <span class="small text-secondary">Showing {{ $entries->count() }} {{ \Illuminate\Support\Str::plural('entry', $entries->count()) }}, newest first</span>
                </x-slot:footer>
            @endif
        </x-card>
    @endif
@endsection
