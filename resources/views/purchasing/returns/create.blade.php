@extends('layouts.app')

@section('title', 'Return to supplier')

@section('content')
    @include('partials.store-closed')
    <x-page-header :title="'Return to supplier '.$number" subtitle="Send back stocked items found faulty after delivery. They leave stock now."
        :breadcrumbs="['Purchasing' => null, 'Supplier returns' => route('purchasing.returns.index'), 'New' => null]" />

    <x-card class="mb-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-sm-6 col-lg-4">
                <label for="delivery" class="form-label">Delivery number</label>
                <input type="search" id="delivery" name="delivery" value="{{ $search }}" class="form-control" placeholder="e.g. DR-0029" required autofocus>
            </div>
            <div class="col-auto"><button class="btn btn-outline-primary">Find delivery</button></div>
        </form>
        @if ($search !== '' && ! $delivery)
            <div class="alert alert-warning small mt-3 mb-0">No delivery {{ $search }}. Check the number on the receiving report.</div>
        @endif
        @unless ($delivery)
            <div class="small text-secondary mt-3">
                Recent:
                @foreach ($recent as $d)
                    <a href="{{ route('purchasing.returns.create', ['delivery' => $d->number]) }}" class="me-2">{{ $d->number }} ({{ $d->supplier }})</a>
                @endforeach
            </div>
        @endunless
    </x-card>

    @if ($delivery)
        <form method="POST" action="{{ route('purchasing.returns.store') }}">
            @csrf
            <input type="hidden" name="delivery_id" value="{{ $delivery->id }}">
            <div class="row g-3">
                <div class="col-lg-8">
                    <x-card :title="$delivery->number.' · '.$delivery->supplier.' · '.\App\Support\Format::date($delivery->date)" flush>
                        @error('items')<div class="alert alert-danger rounded-0 mb-0 small">{{ $message }}</div>@enderror
                        <x-data-table>
                            <x-slot:head>
                                <th>Product</th><th class="ona-num">Accepted</th><th class="ona-num">Returned</th><th class="ona-num">In stock</th>
                                <th class="ona-num" style="width: 7rem">Send back</th>
                            </x-slot:head>
                            @foreach ($lines as $line)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $line->name }}</div>
                                        <div class="small text-secondary">{{ $line->sku }} · @money($line->unit_cost) each</div>
                                        @error("items.{$line->product_id}")<div class="small text-danger">{{ $message }}</div>@enderror
                                    </td>
                                    <td class="ona-num">{{ $line->accepted }}</td>
                                    <td class="ona-num">{{ $line->returned }}</td>
                                    <td class="ona-num">{{ $line->stock }}</td>
                                    <td>
                                        <input type="number" name="items[{{ $line->product_id }}]" value="{{ old("items.{$line->product_id}", 0) }}" min="0" max="{{ $line->returnable }}"
                                            @disabled(! $line->returnable) @class(['form-control form-control-sm text-end', 'is-invalid' => $errors->has("items.{$line->product_id}")])
                                            aria-label="Send back {{ $line->name }}">
                                    </td>
                                </tr>
                            @endforeach
                        </x-data-table>
                    </x-card>
                </div>
                <div class="col-lg-4">
                    <x-card title="Return" class="mb-3">
                        <x-form.textarea name="reason" label="What is wrong" rows="2" required placeholder="e.g. Wrong size delivered" />
                        <label class="form-label">The supplier will<span class="text-danger">*</span></label>
                        @foreach (['replacement' => 'Replace the items (they come back into stock when they arrive)', 'credit' => 'Credit them against invoice '.$delivery->invoice] as $value => $label)
                            <div class="form-check">
                                <input class="form-check-input @error('resolution') is-invalid @enderror" type="radio" name="resolution" id="resolution-{{ $value }}" value="{{ $value }}" @checked(old('resolution', 'replacement') === $value)>
                                <label class="form-check-label" for="resolution-{{ $value }}">{{ $label }}</label>
                            </div>
                        @endforeach
                        @error('resolution')<div class="small text-danger">{{ $message }}</div>@enderror
                    </x-card>
                    <div class="d-grid">
                        <button class="btn btn-primary btn-lg" data-confirm="The items leave stock now." data-confirm-title="Send these items back to {{ $delivery->supplier }}?" data-confirm-variant="warning">
                            <i class="bi bi-arrow-return-left"></i> Record return
                        </button>
                    </div>
                </div>
            </div>
        </form>
    @endif
@endsection
