@extends('layouts.app')

@section('title', 'Returns & exchanges')

@section('content')
    <x-page-header title="Returns &amp; exchanges" subtitle="Only sellable returned items are restocked. Returns require owner approval."
        :breadcrumbs="['Sales' => null, 'Returns & exchanges' => null]">
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#new-return"><i class="bi bi-arrow-return-left me-1"></i>Record return</button>
    </x-page-header>

    <x-card flush>
        <x-data-table>
            <x-slot:head><th>Reference</th><th>Receipt</th><th>Date</th><th>Product</th><th class="ona-num">Qty</th><th>Type</th><th>Condition</th><th>Status</th></x-slot:head>
            @foreach ($returns as $return)
                <tr>
                    <td class="fw-semibold">{{ $return->reference }}</td>
                    <td>{{ $return->sale }}</td>
                    <td>@date($return->date)</td>
                    <td>{{ $return->product }}</td>
                    <td class="ona-num">{{ $return->quantity }}</td>
                    <td>{{ $return->type }}</td>
                    <td><x-status-badge :label="$return->condition" :variant="$return->condition === 'Sellable' ? 'success' : 'danger'" /></td>
                    <td><x-status-badge :label="$return->status" :variant="$return->status === 'Approved' ? 'success' : 'warning'" /></td>
                </tr>
            @endforeach
        </x-data-table>
    </x-card>
@endsection

@push('modals')
    <form method="POST" action="{{ route('sales.returns.store') }}">
        @csrf
        <x-modal id="new-return" title="Record return or exchange">
            <x-form.input name="sale_reference" label="Receipt number" placeholder="SR-0000" required />
            <x-form.input name="product" label="Product" required />
            <x-form.input name="quantity" label="Quantity" type="number" min="1" value="1" required />
            <x-form.select name="type" label="Type" :options="['return' => 'Return', 'exchange' => 'Exchange']" />
            <x-form.select name="condition" label="Condition" :options="['sellable' => 'Sellable (restock)', 'defective' => 'Defective (do not restock)']" />
            <x-form.textarea name="reason" label="Reason" required />
            <x-slot:footer>
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-primary">Submit for approval</button>
            </x-slot:footer>
        </x-modal>
    </form>
@endpush
