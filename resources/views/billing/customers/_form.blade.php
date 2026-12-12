{{--
    Customer fields, shared by create and edit. Needs: $customer (or null).
--}}
<div class="row g-3">
    <div class="col-lg-7">
        <x-card title="Customer details" class="h-100">
            <x-form.input name="name" label="Customer or business name" :value="$customer?->name" required maxlength="120" />
            <div class="row">
                <div class="col-sm-6">
                    <x-form.input name="contact_person" label="Contact person" :value="$customer?->contact_person" maxlength="80" />
                </div>
                <div class="col-sm-6">
                    <x-form.input name="phone" label="Phone" :value="$customer?->phone" required maxlength="30" />
                </div>
            </div>
            <x-form.textarea name="address" label="Address" :value="$customer?->address" rows="2" />
            <x-form.textarea name="notes" label="Notes" :value="$customer?->notes" rows="2" />
        </x-card>
    </div>
    <div class="col-lg-5">
        <x-card title="Credit" class="h-100">
            <x-form.input name="credit_limit" type="number" label="Credit limit" :value="$customer?->credit_limit ?? config('okaynauto.default_credit_limit')" required min="0" step="100"
                :prepend="config('okaynauto.currency.symbol')" help="Most this customer can owe at one time." />

            <label class="form-label" for="payment-terms">Payment terms</label>
            <input type="text" id="payment-terms" class="form-control mb-1" value="{{ \App\Services\Billing\Ledger::termsLabel() }}" disabled>
            <div class="form-text mb-3">The same for every customer. A statement of all the month's credit sales is printed and handed over at month-end. A customer still owing after the due date is put on credit hold.</div>

            <div class="form-check">
                <input class="form-check-input" type="checkbox" id="owner_approved" name="owner_approved" value="1" required
                    @checked(old('owner_approved', (bool) $customer))>
                <label class="form-check-label" for="owner_approved">Approved by the owner as a trusted customer<span class="text-danger">*</span></label>
            </div>
            @if ($customer)
                <div class="form-text">Approved by {{ $customer->approved_by }} on @date($customer->approved_on).</div>
            @endif
        </x-card>
    </div>
</div>
