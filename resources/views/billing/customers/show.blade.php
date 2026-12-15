@extends('layouts.app')

@section('title', $customer->name)

@section('content')
    <x-page-header :title="$customer->name" :subtitle="$customer->contact_person.' · '.$customer->phone"
        :breadcrumbs="['Customers & Billing' => null, 'Customers' => route('billing.customers.index'), $customer->name => null]">
        @canopen('billing.customers.edit')<a href="{{ route('billing.customers.edit', $customer->id) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil"></i> Edit</a>@endcanopen
        @canopen('billing.statements.show')<a href="{{ route('billing.statements.show', ['customer' => $customer->id, 'type' => 'as_of']) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-text"></i> Statement</a>@endcanopen
        @canopen('billing.payments.create')<a href="{{ route('billing.payments.create', ['customer' => $customer->id]) }}" class="btn btn-primary"><i class="bi bi-cash-coin"></i> Receive payment</a>@endcanopen
    </x-page-header>

    @if ($customer->credit_hold)
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-3">
            <i class="bi bi-slash-circle fs-4"></i>
            <div class="flex-grow-1">
                <strong>Credit hold.</strong> @money($customer->overdue) is overdue (oldest {{ $customer->days_overdue }} days).
                @if ($customer->credit_exception)
                    {{ $customer->credit_exception_by }} allowed one more credit sale on @date($customer->credit_exception_at); the next credit sale uses it up.
                @else
                    New credit sales are blocked until it is paid, unless the owner allows an exception.
                @endif
            </div>
            @if (! $customer->credit_exception)
            @canopen('billing.customers.credit-exception')
            <form method="POST" action="{{ route('billing.customers.credit-exception', $customer->id) }}"
                data-confirm="Allow {{ $customer->name }} one more credit sale while overdue?" data-confirm-title="Allow one credit sale?" data-confirm-variant="warning">
                @csrf
                <button class="btn btn-sm btn-warning">Allow one credit sale</button>
            </form>
            @endcanopen
            @endif
        </div>
    @endif

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Balance" :value="\App\Support\Format::money($customer->balance)" icon="receipt" variant="primary"
                :hint="$customer->open_receipts->count().' unpaid '.Str::plural('receipt', $customer->open_receipts->count())" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Overdue" :value="\App\Support\Format::money($customer->overdue)" icon="exclamation-octagon"
                :variant="$customer->overdue > 0 ? 'danger' : 'secondary'" :hint="$customer->terms" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Credit" :value="$customer->credit_hold ? 'On hold' : 'Allowed'" icon="credit-card" :variant="$customer->credit_hold ? 'warning' : 'success'"
                :hint="$customer->credit_hold ? 'Until the overdue balance is paid' : 'No credit limit (trusted customer)'" />
        </div>
        <div class="col-sm-6 col-xl-3">
            <x-stat-card label="Advance" :value="\App\Support\Format::money($customer->advance)" icon="wallet2" variant="secondary" hint="Paid ahead, for future purchases" />
            @if ($customer->advance > 0)
                {{-- Excess payments may be kept as credit or refunded (owner or senior staff). --}}
                @canopen('billing.customers.refund')
                <button type="button" class="btn btn-sm btn-link mt-1" data-bs-toggle="modal" data-bs-target="#refund-advance">
                    <i class="bi bi-arrow-return-left"></i> Refund the advance
                </button>
                @endcanopen
            @endif
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <x-card title="Details" class="h-100">
                <dl class="row mb-0">
                    <dt class="col-5 text-secondary fw-normal">Contact</dt><dd class="col-7">{{ $customer->contact_person }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Phone</dt><dd class="col-7">{{ $customer->phone }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Address</dt><dd class="col-7">{{ $customer->address }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Approved</dt><dd class="col-7">@date($customer->approved_on) by {{ $customer->approved_by }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Status</dt>
                    <dd class="col-7 mb-0">
                        @if ($customer->status)<x-status-badge :status="$customer->status" />@else<span class="text-secondary">No purchases yet</span>@endif
                    </dd>
                </dl>
                @if ($customer->notes)
                    <p class="small text-secondary mt-3 mb-0">{{ $customer->notes }}</p>
                @endif
            </x-card>
        </div>
        <div class="col-lg-8">
            <x-card title="Aging" class="h-100">
                <div class="row text-center g-2">
                    @foreach ($customer->aging['labels'] as $i => $label)
                        <div class="col-6 col-md-3">
                            <div class="small text-secondary">{{ $label }}</div>
                            <div @class(['fs-5 fw-semibold', 'text-danger' => $i > 0 && $customer->aging['values'][$i] > 0])>@money($customer->aging['values'][$i])</div>
                        </div>
                    @endforeach
                </div>
                <p class="small text-secondary mb-0 mt-3">Unpaid amounts by days past their due date.</p>
            </x-card>
        </div>
    </div>

    <x-card title="Unpaid receipts" flush class="mb-3" id="unpaid-receipts">
        <x-slot:actions><span class="small text-secondary">Payments are applied oldest first</span></x-slot:actions>
        @include('billing.payments._receipts', ['receipts' => $unpaid, 'empty' => 'Nothing unpaid'])
        <x-pagination :items="$unpaid" noun="unpaid receipt" />
    </x-card>

    <div class="row g-3">
        <div class="col-lg-7">
            <x-card title="Payments" flush class="h-100" id="payments">
                <x-data-table>
                    <x-slot:head><th>OR no.</th><th>Date</th><th>Method</th><th class="ona-num">Amount</th><th class="ona-num">Advance</th></x-slot:head>
                    @forelse ($payments as $payment)
                        <tr>
                            <td><a href="{{ route('billing.payments.show', $payment->id) }}">{{ $payment->reference }}</a></td>
                            <td>@date($payment->date)</td>
                            <td>{{ $payment->method->label() }}</td>
                            <td class="ona-num">@money($payment->amount)</td>
                            <td class="ona-num {{ $payment->advance > 0 ? 'text-success' : 'text-secondary' }}">@money($payment->advance)</td>
                        </tr>
                    @empty
                        <tr><td colspan="5"><x-empty-state title="No payments yet" /></td></tr>
                    @endforelse
                </x-data-table>
                <x-pagination :items="$payments" noun="payment" />
            </x-card>
        </div>
        <div class="col-lg-5">
            <x-card title="Paid receipts" flush class="h-100" id="paid-receipts">
                <x-data-table>
                    <x-slot:head><th>Receipt</th><th>Date</th><th class="ona-num">Amount</th></x-slot:head>
                    @forelse ($paidReceipts as $receipt)
                        <tr>
                            <td>{{ $receipt->reference }}</td>
                            <td>@date($receipt->date)</td>
                            <td class="ona-num">@money($receipt->amount)</td>
                        </tr>
                    @empty
                        <tr><td colspan="3"><x-empty-state title="No fully paid receipts yet" /></td></tr>
                    @endforelse
                </x-data-table>
                <x-pagination :items="$paidReceipts" noun="paid receipt" />
            </x-card>
        </div>
    </div>

    @if ($customer->advance > 0)
        <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
        <form method="POST" action="{{ route('billing.customers.refund', $customer->id) }}">
            @csrf
            <input type="hidden" name="_modal" value="refund-advance">
            <x-modal id="refund-advance" title="Refund the advance">
                <p class="small text-secondary">
                    {{ $customer->name }} has paid @money($customer->advance) more than they owed. Refund part or all of it;
                    whatever is not refunded stays as credit for their next purchases.
                </p>
                <x-form.input name="amount" type="number" label="Amount to refund" :value="$customer->advance" min="0.01" :max="$customer->advance" step="0.01" required :prepend="config('okaynauto.currency.symbol')" />
                <x-form.select name="method" label="Refunded by" :options="collect(\App\Enums\PaymentMethod::cases())->mapWithKeys(fn ($m) => [$m->value => $m->label()])->all()" selected="cash" required />
                <x-form.input name="reference_no" label="Check number" maxlength="40" help="Required for a check. Not used for cash." data-check-number />
                <x-form.input name="reason" label="Reason" maxlength="255" required placeholder="e.g. Customer asked for the overpayment back" />                @if ($currentUser->needsApproval('billing_payment_correct'))
                    <div class="form-check">
                        <input class="form-check-input @error('owner_approved') is-invalid @enderror" type="checkbox" id="refund-owner-approved" name="owner_approved" value="1" @checked(old('owner_approved'))>
                        <label class="form-check-label" for="refund-owner-approved">The owner approved this</label>
                        @error('owner_approved')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                @endif
                <x-slot:footer>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary">Record refund</button>
                </x-slot:footer>
            </x-modal>
        </form>
    @endif
@endsection
