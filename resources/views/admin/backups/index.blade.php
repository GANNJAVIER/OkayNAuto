@extends('layouts.app')

@section('title', 'Backup & restore')

@php
    $phrase = \App\Services\Admin\BackupService::RESTORE_PHRASE;
    $completed = $backups->where('status', \App\Enums\BackupStatus::Completed);
    $freePercent = $storage['total_mb'] ? round($storage['free_mb'] / $storage['total_mb'] * 100) : null;
@endphp

@section('content')
    <x-page-header title="Backup & restore" subtitle="Copies of the store's database. Restore one if data is lost or entered wrongly."
        :breadcrumbs="['Administration' => null, 'Backup & restore' => null]">
        @include('partials.preview-states')
        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#restore-upload"><i class="bi bi-upload"></i> Restore from file</button>
        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#backup-now"><i class="bi bi-database-down"></i> Back up now</button>
    </x-page-header>

    @if ($loadError)
        @include('partials.load-error', ['what' => 'backups'])
    @else
        @foreach ($recentFailures as $failure)
            <div class="alert alert-danger d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-octagon"></i>
                <div>
                    <strong>The {{ strtolower($failure->type->label()) }} backup on @date($failure->created_at, 'M d, g:i A') failed:</strong> {{ $failure->error }}
                    Check the backup drive, then use <strong>Back up now</strong>.
                </div>
            </div>
        @endforeach

        @if (! $latest)
            <div class="alert alert-warning d-flex align-items-center gap-2">
                <i class="bi bi-exclamation-triangle"></i>
                <div>There is <strong>no good backup</strong> yet. Make one now so the store's data can be recovered.</div>
            </div>
        @endif

        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <x-stat-card label="Last good backup" :value="$latest ? \App\Support\Format::date($latest->created_at, 'M d, g:i A') : 'None'" icon="shield-check"
                    :variant="$latest ? 'success' : 'danger'" :hint="$latest ? $latest->size_mb.' MB · '.$latest->type->label() : 'Back up now'" />
            </div>
            <div class="col-sm-6 col-xl-3">
                <x-stat-card label="Next automatic backup" :value="$schedule->enabled ? \App\Support\Format::date($schedule->next_run, 'M d, g:i A') : 'Off'" icon="clock-history"
                    :variant="$schedule->enabled ? 'primary' : 'warning'" :hint="$schedule->enabled ? 'Every day at '.\App\Support\Format::date($schedule->time, 'g:i A') : 'Automatic backups are turned off'" />
            </div>
            <div class="col-sm-6 col-xl-3">
                <x-stat-card label="Backups kept" :value="$completed->count()" icon="archive" variant="info" :hint="'The newest '.$schedule->keep.' are kept'" />
            </div>
            <div class="col-sm-6 col-xl-3">
                <x-stat-card label="Free space on drive" :value="$freePercent === null ? 'Not found' : number_format($storage['free_mb'] / 1024, 1).' GB'" icon="hdd"
                    :variant="$freePercent === null || $freePercent < 10 ? 'danger' : 'secondary'"
                    :hint="$freePercent === null ? 'The backup folder\'s drive is not connected' : $freePercent.'% free · backups use '.$storage['used_mb'].' MB'" />
            </div>
        </div>

        <div class="row g-3">
            <div class="col-xl-8">
                <x-card title="Backups" flush class="mb-3" id="backup-list">
                    <x-data-table>
                        <x-slot:head>
                            <th>Backup</th>
                            <th>Made</th>
                            <th>Type</th>
                            <th class="ona-num">Size</th>
                            <th>Status</th>
                            <th class="text-end position-relative"><span class="visually-hidden">Actions</span></th>
                        </x-slot:head>

                        @forelse ($backupPage as $backup)
                            @php
                                $failed = $backup->status === \App\Enums\BackupStatus::Failed;
                            @endphp
                            <tr @class(['text-secondary' => $failed])>
                                <td style="min-width: 220px">
                                    <span class="fw-semibold font-monospace small">{{ $backup->file }}</span>
                                    @if ($backup->is_latest)<x-status-badge label="Newest" variant="success" class="ms-1" />@endif
                                    @if ($backup->note)<div class="small text-secondary">{{ $backup->note }}</div>@endif
                                    @if ($failed)<div class="small text-danger"><i class="bi bi-x-circle"></i> {{ $backup->error }}</div>@endif
                                </td>
                                <td class="text-nowrap">@date($backup->created_at, 'M d, Y g:i A')<div class="small text-secondary">{{ $backup->created_by }}</div></td>
                                <td><x-status-badge :status="$backup->type" class="border" /></td>
                                <td class="ona-num">{{ $backup->size_mb ? number_format($backup->size_mb, 1).' MB' : '—' }}</td>
                                <td><x-status-badge :status="$backup->status" /></td>
                                <td class="text-end">
                                    <div class="dropdown">
                                        <button class="btn btn-sm btn-light" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Actions for {{ $backup->file }}">
                                            <i class="bi bi-three-dots"></i>
                                        </button>
                                        <ul class="dropdown-menu dropdown-menu-end">
                                            @unless ($failed)
                                                <li><a class="dropdown-item" href="{{ route('admin.backups.download', $backup->id) }}"><i class="bi bi-download me-2"></i>Download</a></li>
                                                <li>
                                                    <button type="button" class="dropdown-item"
                                                        data-confirm-action="{{ route('admin.backups.restore', $backup->id) }}"
                                                        data-confirm-title="Restore {{ $backup->file }}?"
                                                        data-confirm-message="Everything recorded after {{ \App\Support\Format::date($backup->created_at, 'M d, Y g:i A') }} (sales, payments, stock changes, new users) will be replaced by this backup. A safety copy of the current data is made first. Other users' screens wait until the restore finishes."
                                                        data-confirm-button="Restore backup" data-confirm-variant="danger" data-confirm-reason data-confirm-phrase="{{ $phrase }}">
                                                        <i class="bi bi-arrow-counterclockwise me-2"></i>Restore…
                                                    </button>
                                                </li>
                                                <li><hr class="dropdown-divider"></li>
                                            @endunless
                                            <li>
                                                @if ($backup->is_latest)
                                                    <span class="dropdown-item text-secondary disabled" aria-disabled="true"><i class="bi bi-trash me-2"></i>Delete (newest good backup)</span>
                                                @else
                                                    <button type="button" class="dropdown-item text-danger"
                                                        data-confirm-action="{{ route('admin.backups.destroy', $backup->id) }}" data-confirm-method="DELETE"
                                                        data-confirm-title="Delete {{ $backup->file }}?"
                                                        data-confirm-message="{{ $failed ? 'This failed backup entry will be removed from the list.' : 'The backup file is deleted from the backup drive and cannot be restored afterwards.' }}"
                                                        data-confirm-button="Delete" data-confirm-variant="danger">
                                                        <i class="bi bi-trash me-2"></i>Delete
                                                    </button>
                                                @endif
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6">
                                    <x-empty-state icon="database" title="No backups yet">
                                        Make the first backup now. After that, they run automatically every day.
                                        <div class="mt-3"><button type="button" class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#backup-now"><i class="bi bi-database-down"></i> Back up now</button></div>
                                    </x-empty-state>
                                </td>
                            </tr>
                        @endforelse
                    </x-data-table>
                    <x-pagination :items="$backupPage" noun="backup" />
                </x-card>

                <x-card title="Restore history" flush id="restore-history">
                    <x-data-table>
                        <x-slot:head>
                            <th>Restored</th>
                            <th>From backup</th>
                            <th>Reason</th>
                            <th>Status</th>
                        </x-slot:head>
                        @forelse ($restorePage as $restore)
                            <tr>
                                <td class="text-nowrap">@date($restore->at, 'M d, Y g:i A')<div class="small text-secondary">{{ $restore->by }} &middot; {{ $restore->duration }}</div></td>
                                <td>
                                    <span class="font-monospace small">{{ $restore->from }}</span>
                                    <div class="small text-secondary">Safety copy: {{ $restore->safety_copy }}</div>
                                </td>
                                <td>{{ $restore->reason }}</td>
                                <td><x-status-badge :status="$restore->status" /></td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><x-empty-state icon="arrow-counterclockwise" title="No restores yet">Restores are listed here with who did them and why.</x-empty-state></td></tr>
                        @endforelse
                    </x-data-table>
                    <x-pagination :items="$restorePage" noun="restore" />
                </x-card>
            </div>

            <div class="col-xl-4">
                <x-card title="Standby database" class="mb-3">
                    @if ($replication->role === 'standby')
                        <div class="alert alert-warning small mb-0">
                            The website is connected to a <strong>standby</strong> copy ({{ $replication->address }}): it can show data but not save.
                            Promote it, or point the website back at the main computer.
                        </div>
                    @else
                        <p class="small text-secondary">The database on {{ $replication->address }} is the main copy. A second computer keeps a standby copy, updated within a second of every save.</p>
                        @forelse ($replication->standbys as $standby)
                            <div class="d-flex justify-content-between align-items-start border-top pt-2 mt-2">
                                <div>
                                    <div class="fw-semibold">{{ $standby->address ?? 'Standby computer' }}</div>
                                    <div class="small text-secondary">
                                        @if ($standby->healthy)
                                            {{ number_format($standby->behind_kb, 1) }} KB behind · {{ $standby->lag_seconds ?? 0 }} s lag · last answered {{ \App\Support\Format::date($standby->last_reply, 'g:i:s A') }}
                                        @else
                                            Not receiving updates{{ $standby->last_reply ? ' since '.\App\Support\Format::date($standby->last_reply, 'M d, g:i A') : '' }}. Check that it is on and on the same network.
                                        @endif
                                    </div>
                                </div>
                                <x-status-badge :label="$standby->healthy ? 'Streaming' : ucfirst($standby->state)" :variant="$standby->healthy ? 'success' : 'danger'" />
                            </div>
                        @empty
                            <div class="alert alert-danger small mb-0">No standby computer is set up: if this computer fails, only the backups are left.</div>
                        @endforelse
                    @endif
                </x-card>

                <x-card title="Automatic backups">
                    <form method="POST" action="{{ route('admin.backups.schedule') }}" novalidate>
                        @csrf
                        @method('PUT')
                        <div class="form-check form-switch mb-3">
                            <input type="hidden" name="enabled" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" name="enabled" value="1" id="schedule-enabled" data-enables="#schedule-fields"
                                @checked(old('enabled', $schedule->enabled ? '1' : '0') === '1')>
                            <label class="form-check-label" for="schedule-enabled">Back up every day</label>
                        </div>
                        <fieldset id="schedule-fields">
                            <div class="row">
                                <div class="col-6">
                                    <x-form.input name="time" id="schedule-time" label="Time" type="time" :value="$schedule->time" help="When the store is closed." />
                                </div>
                                <div class="col-6">
                                    <x-form.input name="keep" id="schedule-keep" label="Keep the newest" type="number" min="3" max="90" :value="$schedule->keep" help="3 to 90 backups." />
                                </div>
                            </div>
                        </fieldset>
                        <x-form.input name="location" id="schedule-location" label="Backup folder" :value="$schedule->location" required />

                        <div class="form-check form-switch mb-2">
                            <input type="hidden" name="copy_to_usb" value="0">
                            <input class="form-check-input" type="checkbox" role="switch" name="copy_to_usb" value="1" id="schedule-usb" data-enables="#usb-fields"
                                @checked(old('copy_to_usb', $schedule->copy_to_usb ? '1' : '0') === '1')>
                            <label class="form-check-label" for="schedule-usb">Also copy to a USB drive</label>
                        </div>
                        <fieldset id="usb-fields">
                            <x-form.input name="usb_location" id="schedule-usb-location" label="USB folder" :value="$schedule->usb_location"
                                :help="'Last copied '.\App\Support\Format::date($schedule->last_usb_copy, 'M d, g:i A').'. Keep the drive outside the store.'" />
                        </fieldset>

                        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-check2"></i> Save schedule</button>
                        <p class="small text-secondary text-center mt-2 mb-0">Last changed @date($schedule->updated_at) by {{ $schedule->updated_by }}</p>
                    </form>
                </x-card>
            </div>
        </div>
    @endif

    <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
@endsection

@push('modals')
    <x-modal id="backup-now" title="Back up now">
        <form method="POST" action="{{ route('admin.backups.store') }}" id="backup-now-form" novalidate>
            @csrf
            <input type="hidden" name="_modal" value="backup-now">
            <p>A full copy of the database is saved to <span class="font-monospace small">{{ $schedule->location }}</span>. It takes under a minute; staff can keep working.</p>
            <x-form.input name="note" id="backup-note" label="Note" maxlength="200" placeholder="Optional, e.g. Before the year-end count" />
        </form>
        <x-slot:footer>
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="backup-now-form" class="btn btn-primary"><i class="bi bi-database-down"></i> Start backup</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="restore-upload" title="Restore from a backup file">
        <form method="POST" action="{{ route('admin.backups.upload') }}" id="restore-upload-form" enctype="multipart/form-data" novalidate>
            @csrf
            <input type="hidden" name="_modal" value="restore-upload">
            <div class="alert alert-danger small d-flex gap-2">
                <i class="bi bi-exclamation-triangle"></i>
                <div>All current data is replaced by the file's data. A safety copy is made first. Other users' screens wait until the restore finishes.</div>
            </div>
            <x-form.input name="backup_file" id="restore-file" label="Backup file" type="file" accept=".dump,.backup" required
                :help="'An OkayNAuto backup (.dump or .backup), up to '.\App\Services\Admin\BackupService::MAX_UPLOAD_MB.' MB. For example, a copy from the USB drive.'" />
            <x-form.textarea name="upload_reason" id="restore-reason" label="Reason" rows="2" required placeholder="Why is the data being restored? It is kept in the audit trail." />
            <x-form.input name="upload_confirmation" id="restore-phrase" :label="'Type '.$phrase.' to confirm'" required autocomplete="off" spellcheck="false" :placeholder="$phrase" />
        </form>
        <x-slot:footer>
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="restore-upload-form" class="btn btn-danger"><i class="bi bi-upload"></i> Upload and restore</button>
        </x-slot:footer>
    </x-modal>
@endpush

@push('scripts')
    @vite('resources/js/pages/admin.js')
@endpush
