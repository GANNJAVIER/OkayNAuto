@extends('layouts.app')

@section('title', 'Statements of account')

@section('content')
    <x-page-header title="Statements of account" :subtitle="$period['label'].' · '.\App\Support\Format::date($period['start']).' to '.\App\Support\Format::date($period['end'])"
        :breadcrumbs="['Customers & Billing' => null, 'Statements of account' => null]" />

    <x-card flush>
        <x-slot:actions>
            @include('billing.statements._period', ['months' => $months])
        </x-slot:actions>

        <x-data-table>
            <x-slot:head>
                <th>Customer</th>
                <th>Covers</th>
                <th class="ona-num">Previous balance</th>
                <th class="ona-num">Charges</th>
                <th class="ona-num">Payments</th>
                <th class="ona-num">Balance</th>
                <th></th>
            </x-slot:head>
            @forelse ($rows as $statement)
                <tr>
                    <td><a href="{{ route('billing.customers.show', $statement->customer_id) }}">{{ $statement->customer }}</a></td>
                    <td>
                        {{ $statement->covers }}
                        @if ($statement->start < $period['start'])<div class="small text-danger">Includes overdue months</div>@endif
                    </td>
                    <td class="ona-num">@money($statement->previous_balance)</td>
                    <td class="ona-num">@money($statement->charges)</td>
                    <td class="ona-num">@money($statement->payments)</td>
                    <td class="ona-num fw-semibold">
                        @if ($statement->ending_balance < 0)
                            <span class="text-success">Advance @money(-$statement->ending_balance)</span>
                        @else
                            @money($statement->ending_balance)
                        @endif
                    </td>
                    <td class="text-end">
                        <a href="{{ route('billing.statements.show', ['customer' => $statement->customer_id, 'type' => $period['type'], 'month' => $period['month'], 'date' => $period['date']]) }}" class="small">
                            <i class="bi bi-file-earmark-text"></i> View / print
                        </a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="7"><x-empty-state icon="file-earmark-text" title="No customer activity in this period" /></td></tr>
            @endforelse
            @if ($statements->isNotEmpty())
                <x-slot:foot>
                    <tr class="fw-semibold">
                        <td>Total, all pages</td>
                        <td></td>
                        <td class="ona-num">@money($statements->sum('previous_balance'))</td>
                        <td class="ona-num">@money($statements->sum('charges'))</td>
                        <td class="ona-num">@money($statements->sum('payments'))</td>
                        <td class="ona-num">@money($statements->sum('ending_balance'))</td>
                        <td></td>
                    </tr>
                </x-slot:foot>
            @endif
        </x-data-table>
        <x-pagination :items="$rows" noun="statement" />
    </x-card>
@endsection
