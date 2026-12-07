@extends('layouts.app')

@section('title', 'Audit trail')

@section('content')
    <x-page-header title="Audit trail" subtitle="Changes, cancellations and approvals with user, timestamp and reason."
        :breadcrumbs="['Administration' => null, 'Audit trail' => null]" />

    <x-card flush>
        <x-slot:actions><x-filter-bar dates placeholder="User, action or record" /></x-slot:actions>
        <x-data-table>
            <x-slot:head><th>Timestamp</th><th>User</th><th>Action</th><th>Record</th><th>Reason</th></x-slot:head>
            @foreach ($logs as $log)
                <tr>
                    <td class="text-nowrap">@date($log->timestamp, 'M d, Y g:i A')</td>
                    <td>{{ $log->user }}</td>
                    <td><span class="badge text-bg-light border">{{ $log->action }}</span></td>
                    <td>{{ $log->subject }}</td>
                    <td class="text-secondary">{{ $log->reason }}</td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection
