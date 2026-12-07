@php($supplier ??= null)

<div class="row g-3">
    <div class="col-lg-7">
        <x-card title="Supplier">
            <x-form.input name="name" label="Supplier name" :value="$supplier?->name" required />
            <x-form.textarea name="address" label="Address" :value="$supplier?->address" />
            <div class="row">
                <div class="col-md-6"><x-form.input name="contact" label="Contact number" :value="$supplier?->contact" /></div>
                <div class="col-md-6"><x-form.input name="email" label="Email" type="email" :value="$supplier?->email" /></div>
            </div>
        </x-card>
    </div>
    <div class="col-lg-5">
        <x-card title="Agent and terms">
            <x-form.input name="agent" label="Agent name" :value="$supplier?->agent" />
            <x-form.select name="payment_term" label="Payment terms" required
                :options="collect($terms)->mapWithKeys(fn ($t) => [$t->value => $t->label()])->all()"
                :selected="$supplier?->terms?->value" help="Due date is counted from the delivery date." />
        </x-card>
    </div>
</div>
