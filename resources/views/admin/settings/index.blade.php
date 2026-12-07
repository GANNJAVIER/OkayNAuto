@extends('layouts.app')

@section('title', 'Settings')

@section('content')
    <x-page-header title="Settings" subtitle="Store information printed on receipts and statements, and billing rules."
        :breadcrumbs="['Administration' => null, 'Settings' => null]" />

    <form method="POST" action="{{ route('admin.settings.update') }}">
        @csrf
        @method('PUT')
        <div class="row g-3">
            <div class="col-lg-7">
                <x-card title="Store information">
                    <x-form.input name="store[name]" id="store-name" label="Business name" :value="$settings['store']['name']" required />
                    <x-form.input name="store[branch]" id="store-branch" label="Branch label" :value="$settings['store']['branch']" />
                    <x-form.textarea name="store[address]" id="store-address" label="Address" :value="$settings['store']['address']" />
                    <div class="row">
                        <div class="col-md-6"><x-form.input name="store[contact]" id="store-contact" label="Contact number" :value="$settings['store']['contact']" /></div>
                        <div class="col-md-6"><x-form.input name="store[tin]" id="store-tin" label="TIN" :value="$settings['store']['tin']" /></div>
                    </div>
                </x-card>
            </div>
            <div class="col-lg-5">
                <x-card title="Billing" class="mb-3">
                    <x-form.input name="billing[due_days_after_cutoff]" id="billing-due-days" label="Payment due (days after month-end cutoff)" type="number" min="7" max="15"
                        :value="$settings['billing']['due_days_after_cutoff']" help="Client practice: 7–15 days after the last day of the month." />
                </x-card>
                <x-card title="Inventory">
                    <x-form.input name="inventory[low_stock_threshold]" id="inventory-threshold" label="Default low-stock threshold" type="number" min="0"
                        :value="\App\Services\Inventory\ProductService::DEFAULT_LOW_STOCK_THRESHOLD" help="Pending client approval." />
                </x-card>
            </div>
        </div>
        <div class="d-flex justify-content-end mt-3">
            <button class="btn btn-primary">Save settings</button>
        </div>
    </form>
@endsection
