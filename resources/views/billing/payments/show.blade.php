@extends('layouts.app')

@section('title', $payment->reference)

@section('content')
    <x-page-header :title="'Payment '.$payment->reference" :subtitle="\App\Support\Format::date($payment->date).' · '.$payment->customer"
        :breadcrumbs="['Customers & Billing' => null, 'Customer payments' => route('billing.payments.index'), $payment->reference => null]">
        <a href="{{ route('billing.customers.show', $payment->customer_id) }}" class="btn btn-outline-secondary">View customer</a>
        {{-- Payment corrections: owner or senior staff (Roles & Permissions), always with a reason. --}}
        @if ($payment->status === 'posted')
        @canopen('billing.payments.update')
        <button type="button" class="btn btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#correct-payment">
            <i class="bi bi-pencil-square"></i> Correct
        </button>
        @endcanopen
        @canopen('billing.payments.void')
        <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#void-payment">Void</button>
        @endcanopen
        @endif
    </x-page-header>

    @if ($payment->status === 'voided')
        <div class="alert alert-secondary d-flex gap-3 align-items-start">
            <i class="bi bi-x-circle fs-4"></i>
            <div>
                <strong>Voided</strong> on @date($payment->voided_at) by {{ $payment->voided_by }}. Reason: {{ $payment->void_reason }}
                <div class="small">It stays in the history but counts for nothing: the receipts it paid are unpaid again.</div>
            </div>
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Amount received" :value="\App\Support\Format::money($payment->amount)" icon="cash-coin" variant="success"
                :hint="$payment->method->label().($payment->reference_no ? ' · '.$payment->reference_no : '')" />
        </div>
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Applied to receipts" :value="\App\Support\Format::money($payment->applied)" icon="receipt" variant="primary"
                :hint="$payment->allocations->count().' '.Str::plural('receipt', $payment->allocations->count()).', oldest first'" />
        </div>
        <div class="col-sm-6 col-xl-4">
            <x-stat-card label="Advance" :value="\App\Support\Format::money($payment->advance)" icon="wallet2" variant="secondary" hint="Kept as credit for future purchases" />
        </div>
    </div>

    <x-card title="Applied to" flush>
        <x-data-table>
            <x-slot:head><th>Receipt</th><th>Receipt date</th><th class="ona-num">Applied</th></x-slot:head>
            @forelse ($payment->allocations as $allocation)
                <tr>
                    <td>{{ $allocation->reference }}</td>
                    <td>@date($allocation->date)</td>
                    <td class="ona-num">@money($allocation->amount)</td>
                </tr>
            @empty
                <tr><td colspan="3"><x-empty-state :title="$payment->status === 'voided' ? 'Voided: it pays no receipts' : 'Nothing was owed: the whole amount is an advance'" /></td></tr>
            @endforelse
        </x-data-table>
        <x-slot:footer>
            <span class="small text-secondary">Received by {{ $payment->received_by }}@if ($payment->notes) · {{ $payment->notes }}@endif
                @if ($payment->refunded > 0) · @money($payment->refunded) of its advance refunded @endif</span>
        </x-slot:footer>
    </x-card>

    @if ($payment->corrections->isNotEmpty())
        <x-card title="Corrections" flush class="mt-3">
            <x-data-table>
                <x-slot:head><th>When</th><th>By</th><th>Was</th><th>Now</th><th>Reason</th></x-slot:head>
                @foreach ($payment->corrections as $correction)
                    <tr>
                        <td class="small">@date($correction->at)</td>
                        <td class="small">{{ $correction->by }}</td>
                        <td>@money($correction->old_amount) · {{ $correction->old_method->label() }}{{ $correction->old_reference_no ? ' '.$correction->old_reference_no : '' }}</td>
                        <td>@money($correction->new_amount) · {{ $correction->new_method->label() }}{{ $correction->new_reference_no ? ' '.$correction->new_reference_no : '' }}</td>
                        <td class="small">{{ $correction->reason }}</td>
                    </tr>
                @endforeach
            </x-data-table>
        </x-card>
    @endif

    @if ($payment->status === 'posted')
    <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
    <form method="POST" action="{{ route('billing.payments.update', $payment->id) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="_modal" value="correct-payment">
        <x-modal id="correct-payment" :title="'Correct payment '.$payment->reference">
            <p class="small text-secondary">
                The original stays in the history. The corrected payment is applied again to {{ $payment->customer }}'s oldest unpaid receipts first.
            </p>
            <x-form.input name="amount" type="number" label="Amount received" :value="$payment->amount" min="0.01" step="0.01" required :prepend="config('okaynauto.currency.symbol')" />
            <x-form.select name="method" label="Paid by" :options="collect(\App\Enums\PaymentMethod::cases())->mapWithKeys(fn ($m) => [$m->value => $m->label()])->all()" :selected="$payment->method->value" required />
            <x-form.input name="reference_no" label="Check number" :value="$payment->reference_no" maxlength="40" help="Required for a check. Not used for cash." data-check-number />
            <x-form.input name="reason" modal="correct-payment" label="Reason for the correction" maxlength="255" required placeholder="e.g. Amount typed wrong: the check is for ₱5,000" />
            @if ($currentUser->needsApproval('billing_payment_correct'))
                <div class="form-check">
                    @php($approvalError = old('_modal') === 'correct-payment' ? $errors->first('owner_approved') : null)
                    <input class="form-check-input @if ($approvalError) is-invalid @endif" type="checkbox" id="correct-owner-approved" name="owner_approved" value="1" @checked(old('_modal') === 'correct-payment' && old('owner_approved'))>
                    <label class="form-check-label" for="correct-owner-approved">The owner approved this</label>
                    @if ($approvalError)<div class="invalid-feedback">{{ $approvalError }}</div>@endif
                </div>
            @endif
            <x-slot:footer>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Save correction</button>
            </x-slot:footer>
        </x-modal>
    </form>

    <form method="POST" action="{{ route('billing.payments.void', $payment->id) }}">
        @csrf
        <input type="hidden" name="_modal" value="void-payment">
        <x-modal id="void-payment" :title="'Void payment '.$payment->reference.'?'">
            <p class="small text-secondary">
                The @money($payment->amount) payment stays in the history marked as voided, and the receipts it paid become unpaid again.
                Use this for a payment recorded by mistake.
            </p>
            <x-form.input name="reason" id="void-reason" modal="void-payment" label="Reason for voiding" maxlength="255" required placeholder="e.g. Recorded twice" />
            @if ($currentUser->needsApproval('billing_payment_correct'))
                <div class="form-check">
                    @php($approvalError = old('_modal') === 'void-payment' ? $errors->first('owner_approved') : null)
                    <input class="form-check-input @if ($approvalError) is-invalid @endif" type="checkbox" id="void-owner-approved" name="owner_approved" value="1" @checked(old('_modal') === 'void-payment' && old('owner_approved'))>
                    <label class="form-check-label" for="void-owner-approved">The owner approved this</label>
                    @if ($approvalError)<div class="invalid-feedback">{{ $approvalError }}</div>@endif
                </div>
            @endif
            <x-slot:footer>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-danger">Void payment</button>
            </x-slot:footer>
        </x-modal>
    </form>
    @endif
@endsection
