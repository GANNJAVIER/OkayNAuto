{{--
    Record a payment against a supplier invoice.
    With $payable: fixed to that invoice (invoice page).
    Without: shared by every row of the payables list; suppliers.js fills it
    from the clicked button's data-payment attribute.
--}}
@php($fixed = isset($payable))
<x-modal id="record-payment" title="Record supplier payment">
    <form method="POST" id="record-payment-form" novalidate data-payment-form
        action="{{ $fixed ? route('suppliers.payables.payments.store', $payable->id) : '#' }}"
        data-balance="{{ $fixed ? $payable->balance : '' }}">
        @csrf
        <input type="hidden" name="_modal" value="record-payment">
        <input type="hidden" name="payable_id" value="{{ $fixed ? $payable->id : old('payable_id') }}" data-payment-field="id">

        <div class="rounded border bg-light p-3 mb-3 small">
            <div class="d-flex justify-content-between"><span class="text-secondary">Invoice</span><span class="fw-semibold" data-payment-field="invoice">{{ $fixed ? $payable->invoice : '—' }}</span></div>
            <div class="d-flex justify-content-between"><span class="text-secondary">Supplier</span><span data-payment-field="supplier">{{ $fixed ? $payable->supplier : '—' }}</span></div>
            <div class="d-flex justify-content-between"><span class="text-secondary">Due date</span><span data-payment-field="due">{{ $fixed ? \App\Support\Format::date($payable->due_date) : '—' }}</span></div>
            <div class="d-flex justify-content-between border-top mt-2 pt-2"><span class="text-secondary">Balance</span><span class="fw-semibold ona-tabular" data-payment-field="balance">{{ $fixed ? \App\Support\Format::money($payable->balance) : '—' }}</span></div>
        </div>

        <div class="row g-3">
            <div class="col-sm-6">
                <x-form.input name="amount" id="payment-amount" label="Amount" type="number" step="0.01" min="0.01" :prepend="config('okaynauto.currency.symbol')" required data-payment-amount />
                <div class="d-flex justify-content-between align-items-center mb-3 small" style="margin-top: -.75rem">
                    <button type="button" class="btn btn-link btn-sm p-0" data-payment-full>Pay full balance</button>
                    <span class="text-secondary">After: <span class="ona-tabular" data-payment-field="after">—</span></span>
                </div>
            </div>
            <div class="col-sm-6">
                <x-form.input name="paid_on" id="payment-date" label="Payment date" type="date" :value="\App\Support\SampleData::TODAY" :max="\App\Support\SampleData::TODAY" required />
            </div>
            <div class="col-sm-6">
                {{-- Suppliers are paid by check only, handed to their agent. --}}
                <input type="hidden" name="method" value="check">
                <x-form.input name="method_label" id="payment-method" label="Payment method" value="Check" readonly disabled />
            </div>
            <div class="col-sm-6">
                <x-form.input name="reference" id="payment-reference" label="Check no." placeholder="e.g. MBTC 0045900" required maxlength="40" data-payment-reference />
            </div>
        </div>
        <x-form.textarea name="note" id="payment-note" label="Note" rows="2" placeholder="Optional" />
        <div class="alert alert-warning small py-2 mb-0" data-payment-field="warning" hidden>
            <i class="bi bi-exclamation-triangle"></i> The amount is more than the balance.
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" form="record-payment-form" class="btn btn-primary"><i class="bi bi-check2"></i> Record payment</button>
    </x-slot:footer>
</x-modal>
