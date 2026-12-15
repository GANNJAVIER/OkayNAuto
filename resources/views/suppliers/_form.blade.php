{{--
    Supplier form, shared by create and edit. $supplier is null on create.
    Agent rows are added/removed by resources/js/pages/suppliers.js.
--}}
@php
    // After a failed submit, show exactly the rows that were sent (even none).
    $agents = session()->hasOldInput()
        ? old('agents', [])
        : ($supplier?->agents->map(fn ($a) => (array) $a)->all() ?? [['role' => 'Sales agent']]);
    $primary = (string) old('primary_agent', $supplier ? max(0, (int) $supplier->agents->search(fn ($a) => $a->primary)) : 0);
@endphp

<div class="row g-3">
    <div class="col-xl-8">
        <x-card title="Supplier profile" class="mb-3">
            <div class="row">
                <div class="col-md-8">
                    <x-form.input name="name" label="Supplier name" :value="$supplier?->name" required maxlength="120" placeholder="e.g. Northstar Lubricants Trading" />
                </div>
                <div class="col-md-4">
                    <x-form.select name="payment_term" label="Payment terms" :options="\App\Enums\PaymentTerm::options()"
                        :selected="$supplier?->payment_term?->value" placeholder="Select…" required help="Counted from the delivery date." />
                </div>
                <div class="col-md-4">
                    <x-form.input name="phone" label="Phone" type="tel" :value="$supplier?->phone" required placeholder="09175550142" help="Digits only, 7 to 13 (landline or mobile)." data-input="phone" inputmode="tel" maxlength="16" />
                </div>
                <div class="col-md-4">
                    <x-form.input name="email" label="Email" type="email" :value="$supplier?->email" placeholder="Optional" />
                </div>
                <div class="col-md-4">
                    <x-form.input name="tin" label="TIN" :value="$supplier?->tin" placeholder="000-000-000-000" help="Optional. 12 digits; the dashes are added for you." data-input="tin" inputmode="numeric" maxlength="17" />
                </div>
                <div class="col-12">
                    <x-form.input name="address" label="Address" :value="$supplier?->address" placeholder="Street, barangay, city" />
                </div>
                <div class="col-12">
                    <x-form.textarea name="notes" label="Notes" rows="2" :value="$supplier?->notes" placeholder="Ordering schedule, delivery days, reminders…" />
                </div>
            </div>
        </x-card>

        <x-card title="Agents">
            <x-slot:actions>
                <button type="button" class="btn btn-sm btn-outline-primary" data-agent-add><i class="bi bi-plus-lg"></i> Add agent</button>
            </x-slot:actions>

            <p class="small text-secondary">Orders are placed through supplier agents by text, call, Messenger or visit. Mark the usual contact as primary.</p>

            <div data-agent-list>
                @foreach ($agents as $i => $agent)
                    @include('suppliers._agent-row', ['i' => $i, 'agent' => $agent, 'primary' => $primary === (string) $i])
                @endforeach
            </div>

            <template data-agent-template>
                @include('suppliers._agent-row', ['i' => '__INDEX__', 'agent' => ['role' => 'Sales agent'], 'primary' => false])
            </template>

            <div class="small text-secondary" data-agent-empty @if (count($agents)) hidden @endif>No agents. A supplier can be saved without one.</div>
        </x-card>
    </div>

    <div class="col-xl-4">
        <x-card title="About payment terms" class="mb-3">
            <ul class="list-unstyled small mb-0">
                @foreach (\App\Enums\PaymentTerm::cases() as $term)
                    <li class="d-flex justify-content-between py-1 border-bottom">
                        <span class="fw-semibold">{{ $term->label() }}</span>
                        <span class="text-secondary">
                            @php($delivered = \Illuminate\Support\Carbon::parse(\App\Support\SampleData::TODAY))
                            Delivered {{ $delivered->format('M j') }} → due {{ $delivered->copy()->addDays($term->days())->format('M j') }}
                        </span>
                    </li>
                @endforeach
            </ul>
            <p class="small text-secondary mt-2 mb-0">Each accepted delivery creates a payable, due this many days after delivery. The owner pays the supplier's agent by check.</p>
        </x-card>

        <div class="d-grid gap-2">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> {{ $supplier ? 'Save changes' : 'Save supplier' }}</button>
            <a href="{{ $supplier ? route('suppliers.show', $supplier->id) : route('suppliers.index') }}" class="btn btn-light">Cancel</a>
        </div>
    </div>
</div>
