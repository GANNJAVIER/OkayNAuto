@extends('layouts.app')

@section('title', 'Receive delivery')

@use('App\Enums\RejectReason')
@use('App\Services\Inventory\ProductService')
@use('Illuminate\Support\Str')

@section('content')
    <x-page-header :title="'Receive delivery '.$number" subtitle="Check what arrived against the purchase order. Accepted items go into stock; rejected items go back with the driver."
        :breadcrumbs="['Purchasing' => null, 'Deliveries' => route('purchasing.deliveries.index'), 'Receive' => null]" />

    @if ($notOpen)
        <div class="alert alert-warning">{{ $notOpen->number }} is {{ strtolower($notOpen->status->label()) }}: nothing more is expected on it.</div>
    @endif

    @if (! $order)
        <x-card title="Which order is this delivery for?" flush>
            <x-data-table>
                <x-slot:head>
                    <th>Order</th><th>Supplier</th><th>Expected</th><th class="ona-num">Still to arrive</th><th></th>
                </x-slot:head>
                @forelse ($openOrders as $open)
                    <tr>
                        <td><span class="fw-semibold">{{ $open->number }}</span> <x-status-badge :status="$open->status" /></td>
                        <td>{{ $open->supplier }}</td>
                        <td>@date($open->expected) @if ($open->late)<span class="small text-danger">Late</span>@endif</td>
                        <td class="ona-num">{{ $open->outstanding_qty }} items</td>
                        <td class="text-end"><a href="{{ route('purchasing.deliveries.create', ['order' => $open->id]) }}" class="btn btn-sm btn-primary">Receive</a></td>
                    </tr>
                @empty
                    <tr><td colspan="5">
                        <x-empty-state icon="cart-check" title="No orders are waiting for delivery">
                            A delivery is always received against a @canopen('purchasing.orders.create')<a href="{{ route('purchasing.orders.create') }}">purchase order</a>@else<span>purchase order</span>@endcanopen.
                        </x-empty-state>
                    </td></tr>
                @endforelse
            </x-data-table>
        </x-card>
    @else
        <form method="POST" action="{{ route('purchasing.deliveries.store') }}" data-receive-form novalidate>
            @csrf
            <input type="hidden" name="order_id" value="{{ $order->id }}">

            <div class="row g-3">
                <div class="col-xl-8">
                    <x-card :title="'Items on '.$order->number.' · '.$order->supplier" flush>
                        @error('lines')<div class="alert alert-danger rounded-0 mb-0 small">{{ $message }}</div>@enderror
                        <div class="table-responsive">
                            <table class="table align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Product</th>
                                        <th class="ona-num">To arrive</th>
                                        <th class="ona-num" style="width: 6rem">Accepted</th>
                                        <th class="ona-num" style="width: 6rem">Rejected</th>
                                        <th style="width: 11rem">Reason</th>
                                        <th class="ona-num" style="width: 8rem">Unit cost</th>
                                        <th class="ona-num">Amount</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($order->lines->where('outstanding', '>', 0) as $line)
                                        @php($key = "lines.{$line->product_id}")
                                        <tr data-receive-line data-outstanding="{{ $line->outstanding }}" data-ordered-cost="{{ $line->unit_cost }}">
                                            <td>
                                                <div class="fw-semibold">{{ $line->name }}</div>
                                                <div class="small text-secondary">{{ $line->sku }} · ordered {{ $line->quantity }}@if ($line->accepted + $line->rejected), {{ $line->accepted + $line->rejected }} already arrived @endif</div>
                                                @foreach ($line->conversions as $pack)
                                                    <div class="small text-secondary"><i class="bi bi-box"></i> 1 {{ $pack->unit }} = {{ $pack->quantity }} {{ Str::plural($line->unit, $pack->quantity) }}</div>
                                                @endforeach
                                                @error("$key.accepted")<div class="small text-danger">{{ $message }}</div>@enderror
                                            </td>
                                            <td class="ona-num">
                                                {{ $line->outstanding }}
                                                @if ($packs = ProductService::inPacks($line, $line->outstanding))<div class="small text-secondary text-nowrap">{{ $packs }}</div>@endif
                                            </td>
                                            <td><input type="number" name="lines[{{ $line->product_id }}][accepted]" value="{{ old("$key.accepted", $line->outstanding) }}" min="0" max="{{ $line->outstanding }}" step="1"
                                                data-receive-accepted @class(['form-control form-control-sm text-end', 'is-invalid' => $errors->has("$key.accepted")]) aria-label="Accepted {{ $line->name }}"></td>
                                            <td><input type="number" name="lines[{{ $line->product_id }}][rejected]" value="{{ old("$key.rejected", 0) }}" min="0" max="{{ $line->outstanding }}" step="1"
                                                data-receive-rejected class="form-control form-control-sm text-end" aria-label="Rejected {{ $line->name }}"></td>
                                            <td>
                                                <select name="lines[{{ $line->product_id }}][reject_reason]" data-receive-reason
                                                    @class(['form-select form-select-sm', 'is-invalid' => $errors->has("$key.reject_reason")]) aria-label="Why {{ $line->name }} was rejected">
                                                    <option value="">—</option>
                                                    @foreach (RejectReason::options() as $value => $label)
                                                        <option value="{{ $value }}" @selected(old("$key.reject_reason") === $value)>{{ $label }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td>
                                                <input type="number" name="lines[{{ $line->product_id }}][unit_cost]" value="{{ old("$key.unit_cost", $line->unit_cost) }}" min="0.01" step="0.01"
                                                    data-receive-cost @class(['form-control form-control-sm text-end', 'is-invalid' => $errors->has("$key.unit_cost")]) aria-label="Invoice cost of {{ $line->name }}">
                                                <div class="small text-warning-emphasis" data-receive-cost-note hidden>Ordered at @money($line->unit_cost): the product's cost will change</div>
                                            </td>
                                            <td class="ona-num fw-semibold" data-receive-line-total></td>
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr class="fw-semibold">
                                        <td colspan="2">Accepted goods</td>
                                        <td class="ona-num" data-receive-accepted-total></td>
                                        <td class="ona-num" data-receive-rejected-total></td>
                                        <td colspan="2"></td>
                                        <td class="ona-num fs-5" data-receive-goods></td>
                                    </tr>
                                </tfoot>
                            </table>
                        </div>
                        <x-slot:footer>
                            <span class="small text-secondary">Count every box before accepting. Use the invoice's cost: if it differs from the order, the product's cost and selling price change.</span>
                        </x-slot:footer>
                    </x-card>
                </div>

                <div class="col-xl-4">
                    <x-card title="Supplier's invoice" class="mb-3">
                        <x-form.input name="date" type="date" label="Date received" :value="today()->toDateString()" required :min="$order->date" :max="today()->toDateString()" />
                        <x-form.input name="invoice" label="Invoice number" required maxlength="40" placeholder="As printed on the invoice" />
                        <x-form.input name="invoice_total" type="number" label="Invoice total" required min="0" step="0.01" help="As printed, for everything the agent delivered. Rejected items go back with the agent and are taken off what is payable."
                            :prepend="config('okaynauto.currency.symbol')" data-receive-invoice />
                        <div class="small mb-3" data-receive-difference></div>
                        <x-form.input name="adjustment_note" label="Reason for any difference" maxlength="120" placeholder="e.g. Delivery charge, discount" />
                        <x-form.textarea name="notes" label="Notes" rows="2" maxlength="500" />
                    </x-card>
                    <div class="d-grid gap-2">
                        <button class="btn btn-primary btn-lg" data-confirm="Accepted items go into stock. Rejected items go back with the agent. The rest of the invoice is added to Accounts Payable, to be paid by its due date." data-confirm-title="Receive this delivery?">
                            <i class="bi bi-box-arrow-in-down"></i> Receive delivery
                        </button>
                        <a href="{{ route('purchasing.orders.show', $order->id) }}" class="btn btn-light">Back to {{ $order->number }}</a>
                    </div>
                    <p class="small text-secondary mt-3">
                        Due date: {{ $order->payment_term->label() }} after delivery ({{ $order->supplier }}).
                    </p>
                </div>
            </div>
        </form>
    @endif
@endsection

@push('scripts')
    @vite('resources/js/pages/purchasing.js')
@endpush
