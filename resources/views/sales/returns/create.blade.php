@extends('layouts.app')

@section('title', 'New return')

@use('App\Enums\ItemCondition')
@use('App\Enums\PaymentType')
@use('App\Enums\ReturnResolution')
@use('App\Enums\SaleStatus')

@section('content')
    @include('partials.store-closed')
    <x-page-header title="Return or exchange" :subtitle="'Return '.$number.' · against one receipt'"
        :breadcrumbs="['Sales' => null, 'Returns & exchanges' => route('sales.returns.index'), 'New return' => null]" />

    {{-- Step 1: find the receipt --}}
    <x-card class="mb-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-sm-6 col-lg-4">
                <label for="receipt" class="form-label">Receipt number<span class="text-danger">*</span></label>
                <input type="search" id="receipt" name="receipt" value="{{ $receipt }}" class="form-control" placeholder="e.g. SR-0159" autofocus required>
            </div>
            <div class="col-auto">
                <button class="btn btn-outline-primary"><i class="bi bi-search"></i> Find receipt</button>
            </div>
            <div class="col-12 form-text mt-1">Returns need the receipt. Items can be returned within {{ config('okaynauto.return_days') }} days; later returns need the owner's approval.</div>
        </form>
    </x-card>

    @if ($receipt !== '' && ! $sale)
        <x-card><x-empty-state icon="receipt" title="No receipt {{ $receipt }}">Check the number on the customer's receipt and try again.</x-empty-state></x-card>
    @elseif ($sale && $sale->status === SaleStatus::Cancelled)
        <div class="alert alert-secondary">{{ $sale->number }} was cancelled. Nothing can be returned from it.</div>
    @elseif ($sale && $lines->sum('returnable') === 0)
        <x-card>
            <x-empty-state icon="check2-all" title="Nothing left to return on {{ $sale->number }}">
                Every released item on this receipt was already returned. Pending items are not returnable: they were never handed over.
                <a href="{{ route('sales.show', $sale->id) }}">Open the receipt</a>.
            </x-empty-state>
        </x-card>
    @elseif ($sale)
        {{-- Step 2: what comes back --}}
        <form method="POST" action="{{ route('sales.returns.store') }}" data-return-form>
            @csrf
            <input type="hidden" name="sale_id" value="{{ $sale->id }}">

            <x-card class="mb-3">
                <div class="d-flex flex-wrap justify-content-between gap-3">
                    <div>
                        <div class="fs-5 fw-semibold"><a href="{{ route('sales.show', $sale->id) }}">{{ $sale->number }}</a></div>
                        <div class="small text-secondary">@date($sale->date, 'M d, Y g:i A') · {{ $sale->customer }} · {{ $sale->payment_type->label() }} · @money($sale->total)</div>
                    </div>
                    <div class="text-sm-end small">
                        @php($days = \App\Services\Sales\SaleService::daysSince($sale))
                        <div>{{ $days === 0 ? 'Bought today' : "Bought {$days} ".\Illuminate\Support\Str::plural('day', $days).' ago' }}</div>
                        @if ($sale->payment_type === PaymentType::Credit)
                            <div class="text-secondary">Refunds are credited to {{ $sale->customer }}'s account.</div>
                        @else
                            <div class="text-secondary">Refunds are paid in cash.</div>
                        @endif
                    </div>
                </div>

                @unless ($withinPeriod)
                    <div class="alert alert-warning mt-3 mb-0">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input @error('owner_approved') is-invalid @enderror" id="owner_approved" name="owner_approved" value="1" @checked(old('owner_approved'))>
                            <label class="form-check-label" for="owner_approved">
                                This receipt is past the {{ config('okaynauto.return_days') }}-day return period. <strong>The owner approved this return.</strong>
                            </label>
                            @error('owner_approved')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                    </div>
                @endunless
            </x-card>

            <x-card title="Items to return" flush class="mb-3">
                @error('items')<div class="alert alert-danger rounded-0 mb-0 small">{{ $message }}</div>@enderror
                <x-data-table class="mb-0">
                    <x-slot:head>
                        <th>Item</th>
                        <th class="ona-num">Returnable</th>
                        <th class="ona-num">Price paid</th>
                        <th class="ona-num" style="width: 7rem">Return qty</th>
                        <th style="width: 13rem">Condition</th>
                        <th style="width: 10rem">Customer gets</th>
                        <th class="ona-num">Refund</th>
                    </x-slot:head>
                    @foreach ($lines as $line)
                        @php($key = "items.{$line->product_id}")
                        <tr data-return-line data-price="{{ $line->unit_price }}" data-stock="{{ $line->stock }}" @class(['text-secondary' => ! $line->returnable])>
                            <td>
                                <div class="fw-semibold">{{ $line->name }}</div>
                                <div class="small text-secondary">
                                    {{ $line->quantity }} bought
                                    @if ($line->pending) · {{ $line->pending }} still pending @endif
                                    @if ($line->returned) · {{ $line->returned }} already returned @endif
                                </div>
                            </td>
                            <td class="ona-num">{{ $line->returnable }}</td>
                            <td class="ona-num">@money($line->unit_price)</td>
                            <td class="ona-num">
                                <input type="number" name="items[{{ $line->product_id }}][quantity]" value="{{ old("{$key}.quantity", 0) }}" min="0" max="{{ $line->returnable }}"
                                    @class(['form-control form-control-sm text-end', 'is-invalid' => $errors->has("{$key}.quantity")]) @disabled(! $line->returnable)
                                    data-return-qty aria-label="Return quantity of {{ $line->name }}">
                                @error("{$key}.quantity")<div class="invalid-feedback text-start">{{ $message }}</div>@enderror
                            </td>
                            <td>
                                <select name="items[{{ $line->product_id }}][condition]" @class(['form-select form-select-sm', 'is-invalid' => $errors->has("{$key}.condition")]) @disabled(! $line->returnable) aria-label="Condition">
                                    @foreach (ItemCondition::cases() as $condition)
                                        <option value="{{ $condition->value }}" @selected(old("{$key}.condition", 'sellable') === $condition->value)>{{ $condition->label() }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td>
                                <select name="items[{{ $line->product_id }}][resolution]" @class(['form-select form-select-sm', 'is-invalid' => $errors->has("{$key}.resolution")]) @disabled(! $line->returnable)
                                    data-return-resolution aria-label="Refund or exchange">
                                    @foreach (ReturnResolution::cases() as $resolution)
                                        <option value="{{ $resolution->value }}" @selected(old("{$key}.resolution", 'refund') === $resolution->value)>
                                            {{ $resolution === ReturnResolution::Exchange ? 'Same item ('.$line->stock.' in stock)' : 'Refund' }}
                                        </option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="ona-num fw-semibold" data-return-amount>@money(0)</td>
                        </tr>
                    @endforeach
                    <x-slot:foot>
                        <tr class="fw-semibold">
                            <td colspan="6">Refund total ({{ $sale->payment_type === PaymentType::Credit ? 'credited to account' : 'cash' }})</td>
                            <td class="ona-num" data-return-total>@money(0)</td>
                        </tr>
                    </x-slot:foot>
                </x-data-table>
            </x-card>

            <div class="row g-3">
                <div class="col-lg-7">
                    <x-card>
                        <x-form.textarea name="reason" label="Reason for the return" rows="2" required placeholder="e.g. Wrong model for the customer's car" />
                        <div class="small text-secondary">Refunds use the price on the receipt, not today's price. Exchanges hand over the same item from stock.</div>
                    </x-card>
                </div>
                <div class="col-lg-5">
                    <x-card>
                        <dl class="ona-pos__totals mb-3">
                            <dt>Back to stock</dt><dd data-return-summary="restock">0</dd>
                            <dt>Set aside (damaged)</dt><dd data-return-summary="aside">0</dd>
                            <dt>Exchanged</dt><dd data-return-summary="exchange">0</dd>
                        </dl>
                        <div class="d-flex gap-2 justify-content-end">
                            <a href="{{ route('sales.returns.index') }}" class="btn btn-outline-secondary">Cancel</a>
                            <button type="submit" class="btn btn-primary" data-return-submit>Record return</button>
                        </div>
                    </x-card>
                </div>
            </div>
        </form>
    @endif
@endsection

@push('scripts')
    @vite('resources/js/pages/sales.js')
@endpush
