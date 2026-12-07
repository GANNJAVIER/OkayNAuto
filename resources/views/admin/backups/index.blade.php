@extends('layouts.app')

@section('title', 'Backup & restore')

@section('content')
    <x-page-header title="Backup &amp; restore" subtitle="Local PostgreSQL database backups. Frequency and storage are pending client decisions."
        :breadcrumbs="['Administration' => null, 'Backup & restore' => null]">
        <form method="POST" action="{{ route('admin.backups.store') }}">
            @csrf
            <button class="btn btn-primary"><i class="bi bi-database-down me-1"></i>Back up now</button>
        </form>
    </x-page-header>

    <x-card flush>
        <x-data-table>
            <x-slot:head><th>File</th><th>Created</th><th>Size</th><th>Created by</th><th></th></x-slot:head>
            @foreach ($backups as $backup)
                <tr>
                    <td class="font-monospace small">{{ $backup->file }}</td>
                    <td>@date($backup->created_at, 'M d, Y g:i A')</td>
                    <td>{{ $backup->size }}</td>
                    <td>{{ $backup->created_by }}</td>
                    <td class="text-end">
                        <form method="POST" action="{{ route('admin.backups.restore') }}" class="d-inline"
                            data-confirm="Restore this backup? Current data will be replaced.">
                            @csrf
                            <input type="hidden" name="file" value="{{ $backup->file }}">
                            <button class="btn btn-sm btn-outline-danger">Restore</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection
