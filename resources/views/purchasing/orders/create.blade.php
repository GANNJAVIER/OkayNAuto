@extends('layouts.app')

@section('title', 'New purchase order')

@section('content')
    <x-page-header title="New purchase order"
        :breadcrumbs="['Purchasing' => null, 'Purchase orders' => route('purchasing.orders.index'), 'New' => null]" />

    <form method="POST" action="{{ route('purchasing.orders.store') }}">
        @csrf
        <div class="row g-3">
            <div class="col-lg-4">
                <x-card title="Order details">
                    <x-form.select name="supplier_id" label="Supplier" placeholder="Select supplier" required
                        :options="$suppliers->mapWithKeys(fn ($s) => [$s->id => $s->name.' ('.$s->terms->label().')'])->all()" />
                    <x-form.input name="order_date" label="Order date" type="date" :value="now()->toDateString()" required />
                    <x-form.input name="expected_date" label="Expected delivery" type="date" />
                    <x-form.textarea name="notes" label="Notes" placeholder="e.g. ordered via agent through Messenger" />
                </x-card>
            </div>

            <div class="col-lg-8">
                <x-card title="Items" flush>
                    <x-slot:actions>
                        <button type="button" class="btn btn-sm btn-outline-primary" data-po-add><i class="bi bi-plus-lg me-1"></i>Add item</button>
                    </x-slot:actions>
                    <div class="table-responsive">
                        <table class="table ona-table">
                            <thead><tr><th>Product</th><th style="width: 110px">Qty</th><th style="width: 150px">Unit cost</th><th class="ona-num">Total</th><th></th></tr></thead>
                            <tbody data-po-lines></tbody>
                            <tfoot>
                                <tr><th colspan="3" class="text-end">Order total</th><th class="ona-num" data-po-total>₱0.00</th><th></th></tr>
                            </tfoot>
                        </table>
                    </div>
                    <x-slot:footer>
                        <div class="d-flex justify-content-end gap-2">
                            <a href="{{ route('purchasing.orders.index') }}" class="btn btn-light">Cancel</a>
                            <button name="status" value="draft" class="btn btn-outline-secondary">Save as draft</button>
                            <button name="status" value="ordered" class="btn btn-primary">Place order</button>
                        </div>
                    </x-slot:footer>
                </x-card>
            </div>
        </div>
    </form>

    <template id="po-line-template">
        <tr>
            <td>
                <select name="items[__INDEX__][product_id]" class="form-select form-select-sm" data-po-product required aria-label="Product">
                    <option value="">Select product</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}" data-cost="{{ $product->cost }}">{{ $product->name }}</option>
                    @endforeach
                </select>
            </td>
            <td><input type="number" min="1" value="1" name="items[__INDEX__][quantity]" class="form-control form-control-sm" data-po-qty aria-label="Quantity"></td>
            <td><input type="number" min="0" step="0.01" name="items[__INDEX__][unit_cost]" class="form-control form-control-sm" data-po-cost aria-label="Unit cost"></td>
            <td class="ona-num" data-po-line-total>₱0.00</td>
            <td class="text-end"><button type="button" class="btn btn-sm btn-link text-danger" data-po-remove aria-label="Remove"><i class="bi bi-x-lg"></i></button></td>
        </tr>
    </template>
@endsection

@push('scripts')
    @vite('resources/js/pages/purchase-order-form.js')
@endpush
