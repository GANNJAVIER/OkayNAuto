@php($customer ??= null)

<x-card title="Customer details">
    <div class="row">
        <div class="col-md-6"><x-form.input name="name" label="Customer / company name" :value="$customer?->name" required /></div>
        <div class="col-md-6"><x-form.input name="contact_person" label="Contact person" :value="$customer?->contact_person" /></div>
        <div class="col-md-6"><x-form.input name="contact" label="Contact number" :value="$customer?->contact" /></div>
        <div class="col-md-6"><x-form.input name="email" label="Email" type="email" /></div>
        <div class="col-12"><x-form.textarea name="address" label="Address" :value="$customer?->address" /></div>
    </div>
    <div class="form-check">
        <input type="hidden" name="credit_restricted" value="0">
        <input class="form-check-input" type="checkbox" name="credit_restricted" value="1" id="credit_restricted" @checked($customer?->credit_restricted)>
        <label class="form-check-label" for="credit_restricted">Restrict further credit purchases (overdue account)</label>
    </div>
    <p class="small text-secondary mt-2 mb-0"><i class="bi bi-shield-check me-1"></i>Trusted customer accounts require owner approval. There is no credit limit.</p>
</x-card>
