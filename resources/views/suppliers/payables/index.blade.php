@extends('layouts.app')

@section('title', 'Accounts payable')

@section('content')
    <x-page-header title="Accounts payable" subtitle="Supplier invoices, due dates and payments."
        :breadcrumbs="['Suppliers' => route('suppliers.index'), 'Accounts payable' => null]" />

    <div class="row g-3 mb-3">
        <div class="col-sm-4"><x-stat-card label="Total unpaid" :value="\App\Support\Format::money($payables->sum(fn ($p) => $p->amount - $p->paid))" icon="wallet2" variant="warning" /></div>
        <div class="col-sm-4"><x-stat-card label="Overdue" :value="\App\Support\Format::money($payables->where('status', \App\Enums\BalanceStatus::Overdue)->sum(fn ($p) => $p->amount - $p->paid))" icon="alarm" variant="danger" /></div>
        <div class="col-sm-4"><x-stat-card label="Open invoices" :value="$payables->where('status', '!=', \App\Enums\BalanceStatus::Paid)->count()" icon="receipt" /></div>
    </div>

    <x-card flush>
        <x-slot:actions><x-filter-bar dates placeholder="Supplier or invoice" /></x-slot:actions>
        <x-data-table>
            <x-slot:head><th>Supplier</th><th>Invoice</th><th>Delivered</th><th>Due date</th><th class="ona-num">Amount</th><th class="ona-num">Paid</th><th class="ona-num">Balance</th><th>Status</th><th></th></x-slot:head>
            @foreach ($payables as $payable)
                <tr>
                    <td>{{ $payable->supplier }}</td>
                    <td>{{ $payable->invoice }}<div class="small text-secondary">{{ $payable->delivery }}</div></td>
                    <td>@date($payable->delivered_at)</td>
                    <td>@date($payable->due_date)</td>
                    <td class="ona-num">@money($payable->amount)</td>
                    <td class="ona-num">@money($payable->paid)</td>
                    <td class="ona-num fw-semibold">@money($payable->amount - $payable->paid)</td>
                    <td><x-status-badge :status="$payable->status" /></td>
                    <td class="text-end">
                        @if ($payable->status !== \App\Enums\BalanceStatus::Paid)
                            <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#pay-{{ $payable->id }}">Record payment</button>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection

@push('modals')
    @foreach ($payables->where('status', '!=', \App\Enums\BalanceStatus::Paid) as $payable)
        <form method="POST" action="{{ route('suppliers.payables.pay', $payable->id) }}">
            @csrf
            <x-modal :id="'pay-'.$payable->id" :title="'Pay '.$payable->supplier.' · '.$payable->invoice">
                <x-form.input name="amount" label="Amount" type="number" step="0.01" prepend="₱" :value="$payable->amount - $payable->paid" :id="'amount-'.$payable->id" required />
                <x-form.input name="paid_at" label="Payment date" type="date" :value="now()->toDateString()" :id="'paid-at-'.$payable->id" required />
                <x-form.select name="method" label="Method" :options="['cash' => 'Cash', 'check' => 'Check', 'bank_transfer' => 'Bank transfer']" :id="'method-'.$payable->id" />
                <x-form.input name="reference" label="Reference no." :id="'reference-'.$payable->id" />
                <x-slot:footer>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary">Record payment</button>
                </x-slot:footer>
            </x-modal>
        </form>
    @endforeach
@endpush
