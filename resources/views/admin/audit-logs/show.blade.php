@extends('layouts.app')

@section('title', 'Audit entry #'.$entry->id)

@section('content')
    <x-page-header :title="$entry->action" :subtitle="'Audit entry #'.$entry->id.' · '.\App\Support\Format::date($entry->at, 'M d, Y g:i A')"
        :breadcrumbs="['Administration' => null, 'Audit trail' => route('admin.audit-logs.index'), 'Entry #'.$entry->id => null]">
        <div class="btn-group">
            @if ($entry->older_id)
                <a href="{{ route('admin.audit-logs.show', $entry->older_id) }}" class="btn btn-outline-secondary"><i class="bi bi-chevron-left"></i> Older</a>
            @else
                <button type="button" class="btn btn-outline-secondary" disabled><i class="bi bi-chevron-left"></i> Older</button>
            @endif
            @if ($entry->newer_id)
                <a href="{{ route('admin.audit-logs.show', $entry->newer_id) }}" class="btn btn-outline-secondary">Newer <i class="bi bi-chevron-right"></i></a>
            @else
                <button type="button" class="btn btn-outline-secondary" disabled>Newer <i class="bi bi-chevron-right"></i></button>
            @endif
        </div>
        <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
    </x-page-header>

    <div class="row g-3">
        <div class="col-lg-4">
            <x-card title="Details">
                <x-slot:actions><x-status-badge :status="$entry->event" /></x-slot:actions>
                <dl class="row small mb-0">
                    <dt class="col-5 text-secondary fw-normal">When</dt>
                    <dd class="col-7">@date($entry->at, 'M d, Y g:i A')</dd>
                    <dt class="col-5 text-secondary fw-normal">User</dt>
                    <dd class="col-7">
                        @if ($entry->user_id)
                            <a href="{{ route('admin.users.show', $entry->user_id) }}">{{ $entry->user }}</a>
                            <div class="text-secondary">{{ $entry->role->label() }}</div>
                        @else
                            System <div class="text-secondary">Automatic task</div>
                        @endif
                    </dd>
                    <dt class="col-5 text-secondary fw-normal">Module</dt>
                    <dd class="col-7">{{ $entry->module }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Reference</dt>
                    <dd class="col-7 fw-semibold">{{ $entry->reference ?? '—' }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Computer</dt>
                    <dd class="col-7">{{ $entry->device }}</dd>
                    <dt class="col-5 text-secondary fw-normal">IP address</dt>
                    <dd class="col-7 mb-0 ona-tabular">{{ $entry->ip }}</dd>
                </dl>
            </x-card>
        </div>

        <div class="col-lg-8">
            <x-card title="What happened" class="mb-3">
                <p @class(['mb-0' => ! $entry->reason, 'text-secondary' => ! $entry->description])>{{ $entry->description ?? 'No further details were recorded.' }}</p>
                @if ($entry->reason)
                    <div class="border-start border-3 ps-3 mt-3">
                        <div class="small text-secondary">Reason given</div>
                        {{ $entry->reason }}
                    </div>
                @endif
            </x-card>

            <x-card title="Changes" flush class="mb-3">
                <x-data-table>
                    <x-slot:head>
                        <th>Field</th>
                        <th>Before</th>
                        <th>After</th>
                    </x-slot:head>
                    @forelse ($entry->changes as $change)
                        <tr>
                            <td class="fw-semibold">{{ $change->field }}</td>
                            <td class="text-secondary">@if ($change->old === null)<span class="fst-italic">(none)</span>@else<span class="text-decoration-line-through">{{ $change->old }}</span>@endif</td>
                            <td>{{ $change->new ?? '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><x-empty-state icon="dash-circle" title="No field changes">This entry records an action, not a change to saved values.</x-empty-state></td></tr>
                    @endforelse
                </x-data-table>
            </x-card>

            @if ($entry->related->isNotEmpty())
                <x-card :title="'Other entries for '.$entry->reference" flush>
                    <ul class="list-group list-group-flush">
                        @foreach ($entry->related as $related)
                            <li class="list-group-item d-flex justify-content-between align-items-center gap-2">
                                <span>
                                    <a href="{{ route('admin.audit-logs.show', $related->id) }}">{{ $related->action }}</a>
                                    <span class="small text-secondary">by {{ $related->user }}</span>
                                </span>
                                <span class="small text-secondary text-nowrap">@date($related->at, 'M d, g:i A')</span>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>
    </div>
@endsection
