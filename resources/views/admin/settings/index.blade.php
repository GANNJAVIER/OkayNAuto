@extends('layouts.app')

@section('title', 'Settings')

@php
    // Checkbox state: the submitted value after a failed save, else the saved value.
    $checked = fn (string $name, bool $saved) => old($name, $saved ? '1' : '0') === '1';
    $symbol = config('okaynauto.currency.symbol');
@endphp

@section('content')
    <x-page-header title="Settings" subtitle="Store details and the rules the whole system follows. Each section is saved on its own."
        :breadcrumbs="['Administration' => null, 'Settings' => null]" />

    <div class="row g-3">
        <div class="col-lg-3">
            <div class="card">
                <div class="card-body p-2">
                    <div class="nav flex-column nav-pills" role="tablist" aria-orientation="vertical" data-hash-tabs>
                        @foreach ($sections as $key => $section)
                            <button type="button" @class(['nav-link text-start d-flex align-items-center gap-2', 'active' => $key === $active])
                                id="tab-{{ $key }}" data-bs-toggle="pill" data-bs-target="#pane-{{ $key }}" role="tab"
                                aria-controls="pane-{{ $key }}" aria-selected="{{ $key === $active ? 'true' : 'false' }}">
                                <i class="bi bi-{{ $section->icon }}"></i> {{ $section->title }}
                                @if ($errors->any() && old('_section') === $key)<i class="bi bi-exclamation-circle-fill text-danger ms-auto"></i>@endif
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-9">
            <div class="tab-content">
                @foreach ($sections as $key => $section)
                    @php
                        $v = $section->values;
                    @endphp
                    <div @class(['tab-pane fade', 'show active' => $key === $active]) id="pane-{{ $key }}" role="tabpanel" aria-labelledby="tab-{{ $key }}" tabindex="0">
                        <form method="POST" action="{{ route('admin.settings.update', $key) }}" novalidate @if ($key === 'store') enctype="multipart/form-data" @endif>
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="_section" value="{{ $key }}">

                            <x-card :title="$section->title">
                                <p class="small text-secondary">{{ $section->description }}</p>

                                @switch($key)
                                    @case('store')
                                        <div class="row">
                                            <div class="col-md-8"><x-form.input name="store_name" label="Store name" :value="$v->store_name" required maxlength="120" /></div>
                                            <div class="col-md-4"><x-form.input name="branch" label="Branch" :value="$v->branch" maxlength="80" /></div>
                                            <div class="col-12"><x-form.input name="address" label="Address" :value="$v->address" required maxlength="255" /></div>
                                            <div class="col-md-4"><x-form.input name="contact" label="Contact number" type="tel" :value="$v->contact" required data-input="phone" inputmode="tel" maxlength="16" /></div>
                                            <div class="col-md-4"><x-form.input name="email" label="Email" type="email" :value="$v->email" placeholder="Optional" /></div>
                                            <div class="col-md-4"><x-form.input name="tin" label="TIN" :value="$v->tin" placeholder="000-000-000-000" help="Optional. 12 digits; the dashes are added for you." data-input="tin" inputmode="numeric" maxlength="17" /></div>
                                        </div>
                                        <div class="d-flex align-items-center gap-3">
                                            <img src="{{ asset('images/logo.png') }}" alt="Current logo" class="border rounded p-1 bg-dark" style="height: 56px">
                                            <div class="flex-grow-1">
                                                <x-form.input name="logo" label="Logo" type="file" accept="image/png,image/jpeg" help="PNG or JPG, up to 2 MB. Leave empty to keep the current logo." />
                                            </div>
                                        </div>
                                        @break

                                    @case('receipts')
                                        <div class="row">
                                            <div class="col-md-6">
                                                <x-form.select name="receipt_paper" label="Receipt paper" :options="['58mm' => '58 mm (small printer)', '80mm' => '80 mm (standard)']" :selected="$v->receipt_paper" required />
                                            </div>
                                            <div class="col-md-6">
                                                <x-form.input name="receipt_copies" label="Copies per sale" type="number" min="1" max="3" :value="$v->receipt_copies" required />
                                            </div>
                                        </div>
                                        <div class="form-check form-switch mb-2">
                                            <input type="hidden" name="vat_registered" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" name="vat_registered" value="1" id="vat_registered" data-enables="#vat-fields" @checked($checked('vat_registered', $v->vat_registered))>
                                            <label class="form-check-label" for="vat_registered">The store is VAT-registered (show VAT on receipts)</label>
                                        </div>
                                        <fieldset id="vat-fields" class="col-md-6">
                                            <x-form.input name="vat_rate" label="VAT rate" type="number" step="0.01" min="0" max="30" :value="$v->vat_rate" help="Percent. 12% in the Philippines." />
                                        </fieldset>
                                        <x-form.textarea name="receipt_footer" label="Message at the bottom of receipts" rows="2" maxlength="200" :value="$v->receipt_footer" />
                                        @break

                                    @case('pricing')
                                        @php
                                            $rates = array_map('intval', (array) old('markup_rates', $v->markup_rates));
                                        @endphp
                                        <fieldset class="mb-3">
                                            <legend class="form-label fs-6">Markup choices<span class="text-danger">*</span></legend>
                                            <div class="d-flex flex-wrap gap-2">
                                                @foreach (\App\Services\Admin\SettingService::MARKUP_CHOICES as $rate)
                                                    <input type="checkbox" class="btn-check" name="markup_rates[]" id="markup-{{ $rate }}" value="{{ $rate }}" autocomplete="off" @checked(in_array($rate, $rates, true))>
                                                    <label class="btn btn-sm btn-outline-primary" for="markup-{{ $rate }}">{{ $rate }}%</label>
                                                @endforeach
                                            </div>
                                            @error('markup_rates')<div class="small text-danger mt-1">{{ $message }}</div>@enderror
                                            <div class="form-text">The markups offered when adding or editing a product.</div>
                                        </fieldset>
                                        <div class="col-md-6">
                                            <x-form.select name="default_markup" label="Default markup for new products" required
                                                :options="collect(\App\Services\Admin\SettingService::MARKUP_CHOICES)->mapWithKeys(fn ($r) => [$r => $r.'%'])->all()" :selected="$v->default_markup" />
                                        </div>
                                        <div class="alert alert-light border small mb-0">
                                            <i class="bi bi-info-circle"></i> Example: cost {{ $symbol }}180.00 + 30% = {{ $symbol }}234.00, rounded to <strong>{{ $symbol }}235.00</strong>.
                                            Changing these choices does not change existing prices or past sales.
                                        </div>
                                        @break

                                    @case('billing')
                                        <div class="row">
                                            <div class="col-md-6">
                                                <x-form.input name="billing_due_days" label="Days to pay after the month ends" type="number" min="1" max="30" :value="$v->billing_due_days" required
                                                    :help="'With '.$v->billing_due_days.', November\'s statement is due Dec '.$v->billing_due_days.'.'" />
                                            </div>
                                        </div>
                                        <div class="form-check form-switch">
                                            <input type="hidden" name="auto_credit_hold" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" name="auto_credit_hold" value="1" id="auto_credit_hold" @checked($checked('auto_credit_hold', $v->auto_credit_hold))>
                                            <label class="form-check-label" for="auto_credit_hold">Put customers with an overdue receipt on credit hold automatically</label>
                                        </div>
                                        @break

                                    @case('inventory')
                                        <div class="row">
                                            <div class="col-md-6">
                                                <x-form.input name="low_stock_default" label="Default low-stock level" type="number" min="0" max="1000" :value="$v->low_stock_default" required help="New products start at this level; set each product's own level on its product form." />
                                            </div>
                                            <div class="col-md-6">
                                                <x-form.input name="count_reminder_days" label="Remind to do a physical count every" type="number" min="7" max="365" :value="$v->count_reminder_days" required help="Days." />
                                            </div>
                                        </div>
                                        <div class="form-check form-switch">
                                            <input type="hidden" name="allow_negative_stock" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" name="allow_negative_stock" value="1" id="allow_negative_stock" @checked($checked('allow_negative_stock', $v->allow_negative_stock))>
                                            <label class="form-check-label" for="allow_negative_stock">Allow selling items the system shows as out of stock</label>
                                        </div>
                                        @break

                                    @case('security')
                                        <div class="row">
                                            <div class="col-md-6">
                                                <x-form.input name="min_password_length" label="Minimum password length" type="number" min="8" max="32" :value="$v->min_password_length" required help="Characters, 8 to 32." />
                                            </div>
                                            <div class="col-md-6">
                                                <x-form.input name="max_failed_attempts" label="Lock an account after" type="number" min="3" max="10" :value="$v->max_failed_attempts" required help="Wrong passwords in a row. The owner unlocks it." />
                                            </div>
                                            <div class="col-md-6">
                                                <x-form.input name="session_timeout" label="Sign out after no activity for" type="number" min="5" max="240" :value="$v->session_timeout" required help="Minutes." />
                                            </div>
                                            <div class="col-md-6">
                                                <x-form.input name="password_expiry_days" label="Ask for a new password every" type="number" min="0" max="365" :value="$v->password_expiry_days" required help="Days. 0 = never." />
                                            </div>
                                            <div class="col-md-6">
                                                <x-form.input name="backup_reminder_days" label="Remind me to back up after" type="number" min="1" max="90" :value="$v->backup_reminder_days" required help="Days without a successful backup. Shown on the dashboard." />
                                            </div>
                                        </div>
                                        @break
                                @endswitch

                                <x-slot:footer>
                                    <div class="d-flex justify-content-between align-items-center gap-2">
                                        <span class="small text-secondary">Last changed @date($section->updated_at) by {{ $section->updated_by }}</span>
                                        <button type="submit" class="btn btn-primary"><i class="bi bi-check2"></i> Save {{ strtolower($section->title) }}</button>
                                    </div>
                                </x-slot:footer>
                            </x-card>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @vite('resources/js/pages/admin.js')
@endpush
