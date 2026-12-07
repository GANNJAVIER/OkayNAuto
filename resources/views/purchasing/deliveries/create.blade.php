@extends('layouts.app')

@section('title', 'Receive delivery')

@section('content')
    <x-page-header title="Receive delivery" subtitle="Verify delivered items against the purchase order. Partial deliveries are allowed."
        :breadcrumbs="['Purchasing' => null, 'Deliveries' => route('purchasing.deliveries.index'), 'Receive' => null]" />

    <form method="POST" action="{{ route('purchasing.deliveries.store') }}">
        @csrf
        <div class="row g-3">
            <div class="col-lg-4">
                <x-card title="Delivery details">
                    <x-form.select name="purchase_order_id" label="Purchase order" required :selected="$order->id"
                        :options="$openOrders->mapWithKeys(fn ($o) => [$o->id => $o->reference.' · '.$o->supplier])->all()" />
                    <x-form.input name="delivery_number" label="Supplier DR / invoice no." required />
                    <x-form.input name="received_at" label="Date received" type="date" :value="now()->toDateString()" required />
                    <x-form.textarea name="notes" label="Notes" />
                </x-card>
            </div>
            <div class="col-lg-8">
                <x-card :title="'Items on '.$order->reference" flush>
                    <x-data-table>
                        <x-slot:head><th>Product</th><th class="ona-num">Outstanding</th><th style="width: 110px">Accepted</th><th style="width: 110px">Rejected</th><th style="width: 170px">Reason</th></x-slot:head>
                        @foreach ($order->items as $i => $item)
                            <tr>
                                <td>{{ $item->product }}<div class="small text-secondary">{{ $item->unit }}</div></td>
                                <td class="ona-num">{{ $item->ordered - $item->received }}</td>
                                <td><input type="number" min="0" name="items[{{ $i }}][accepted]" class="form-control form-control-sm" value="{{ $item->ordered - $item->received }}" aria-label="Accepted"></td>
                                <td><input type="number" min="0" name="items[{{ $i }}][rejected]" class="form-control form-control-sm" value="0" aria-label="Rejected"></td>
                                <td>
                                    <select name="items[{{ $i }}][reason]" class="form-select form-select-sm" aria-label="Rejection reason">
                                        <option value="">—</option><option>Damaged</option><option>Incorrect item</option><option>Expired</option>
                                    </select>
                                </td>
                            </tr>
                        @endforeach
                    </x-data-table>
                    <x-slot:footer>
                        <div class="d-flex justify-content-end gap-2">
                            <a href="{{ route('purchasing.deliveries.index') }}" class="btn btn-light">Cancel</a>
                            <button class="btn btn-primary">Accept and stock-in</button>
                        </div>
                    </x-slot:footer>
                </x-card>
            </div>
        </div>
    </form>
@endsection
