@extends('layouts.app')

@section('title', $supplier->name)

@php
    $inactive = $supplier->status === \App\Enums\SupplierStatus::Inactive;
    $openPayables = $supplier->payables->where('balance', '>', 0);
    $overdueCount = $openPayables->where('status', \App\Enums\BalanceStatus::Overdue)->count();
@endphp

@section('content')
    <x-page-header :title="$supplier->name" :breadcrumbs="['Suppliers' => route('suppliers.index'), $supplier->name => null]">
        <a href="{{ route('suppliers.edit', $supplier->id) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil"></i> Edit</a>
        @unless ($inactive)
            <a href="{{ route('purchasing.orders.create', ['supplier' => $supplier->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-cart-plus"></i> New purchase order</a>
        @endunless
        @if ($openPayables->isNotEmpty())
            <a href="{{ route('suppliers.payables.index', ['supplier' => $supplier->id, 'status' => 'open']) }}" class="btn btn-primary"><i class="bi bi-cash-coin"></i> Pay invoices</a>
        @endif
        <div class="dropdown">
            <button class="btn btn-light" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions"><i class="bi bi-three-dots-vertical"></i></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li><button type="button" class="dropdown-item" onclick="window.print()"><i class="bi bi-printer me-2"></i>Print profile</button></li>
                <li><hr class="dropdown-divider"></li>
                <li>@include('suppliers._status-action', ['supplier' => $supplier, 'class' => 'dropdown-item'])</li>
            </ul>
        </div>
    </x-page-header>

    @if ($inactive)
        <div class="alert alert-secondary d-flex align-items-center gap-2">
            <i class="bi bi-slash-circle"></i>
            <div>This supplier is <strong>inactive</strong>. It is kept for its history but cannot be picked for new purchase orders.</div>
        </div>
    @endif

    @if ($supplier->overdue > 0)
        <div class="alert alert-danger d-flex align-items-center gap-2">
            <i class="bi bi-exclamation-octagon"></i>
            <div>
                <strong>@money($supplier->overdue) overdue</strong> on {{ $overdueCount }} {{ \Illuminate\Support\Str::plural('invoice', $overdueCount) }}.
                <a href="{{ route('suppliers.payables.index', ['supplier' => $supplier->id, 'status' => 'overdue']) }}" class="alert-link">Review overdue invoices</a>
            </div>
        </div>
    @endif

    <div class="row g-3">
        {{-- Details panel --}}
        <div class="col-lg-4">
            <x-card title="Details" class="mb-3">
                <x-slot:actions>
                    <x-status-badge :status="$supplier->status" />
                </x-slot:actions>

                <dl class="row small mb-0">
                    <dt class="col-5 text-secondary fw-normal">Code</dt>
                    <dd class="col-7">{{ $supplier->code }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Payment terms</dt>
                    <dd class="col-7">
                        <x-status-badge :status="$supplier->payment_term" class="border" />
                        <div class="text-secondary mt-1">{{ $supplier->payment_term->days() ? $supplier->payment_term->days().' days after delivery' : 'Paid upon delivery' }}</div>
                    </dd>
                    <dt class="col-5 text-secondary fw-normal">Phone</dt>
                    <dd class="col-7"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $supplier->phone) }}">{{ $supplier->phone }}</a></dd>
                    <dt class="col-5 text-secondary fw-normal">Email</dt>
                    <dd class="col-7 text-break">@if ($supplier->email)<a href="mailto:{{ $supplier->email }}">{{ $supplier->email }}</a>@else<span class="text-secondary">—</span>@endif</dd>
                    <dt class="col-5 text-secondary fw-normal">Address</dt>
                    <dd class="col-7">{{ $supplier->address ?: '—' }}</dd>
                    <dt class="col-5 text-secondary fw-normal">TIN</dt>
                    <dd class="col-7">{{ $supplier->tin ?: '—' }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Supplier since</dt>
                    <dd class="col-7">@date($supplier->since)</dd>
                    @if ($supplier->notes)
                        <dt class="col-12 text-secondary fw-normal">Notes</dt>
                        <dd class="col-12 mb-0">{{ $supplier->notes }}</dd>
                    @endif
                </dl>
            </x-card>

            <x-card title="Agents" flush>
                <x-slot:actions>
                    <a href="{{ route('suppliers.edit', $supplier->id) }}" class="small">Manage</a>
                </x-slot:actions>

                @if ($supplier->agents->isEmpty())
                    <x-empty-state icon="person-x" title="No agents recorded">
                        <a href="{{ route('suppliers.edit', $supplier->id) }}">Add an agent</a> to know who to contact for orders.
                    </x-empty-state>
                @else
                    <ul class="list-group list-group-flush">
                        @foreach ($supplier->agents as $agent)
                            <li class="list-group-item">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="fw-semibold">{{ $agent->name }}</span>
                                    @if ($agent->primary)<x-status-badge label="Primary" variant="primary" />@endif
                                </div>
                                <div class="small text-secondary">{{ $agent->role }}</div>
                                <div class="small mt-1 d-flex flex-wrap gap-3">
                                    @if ($agent->phone)<a href="tel:{{ preg_replace('/[^0-9+]/', '', $agent->phone) }}"><i class="bi bi-telephone"></i> {{ $agent->phone }}</a>@endif
                                    @if ($agent->messenger)<span class="text-secondary"><i class="bi bi-messenger"></i> {{ $agent->messenger }}</span>@endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        <div class="col-lg-8">
            <div class="row g-3 mb-3">
                <div class="col-sm-4">
                    <x-stat-card label="Balance" :value="\App\Support\Format::money($supplier->balance)" icon="wallet2" variant="warning"
                        :hint="$supplier->open_invoices.' open '.\Illuminate\Support\Str::plural('invoice', $supplier->open_invoices)" />
                </div>
                <div class="col-sm-4">
                    <x-stat-card label="Overdue" :value="\App\Support\Format::money($supplier->overdue)" icon="exclamation-octagon" :variant="$supplier->overdue > 0 ? 'danger' : 'secondary'" />
                </div>
                <div class="col-sm-4">
                    <x-stat-card label="Paid to supplier" :value="\App\Support\Format::money($supplier->paid_total)" icon="check2-circle" variant="success" hint="Posted payments" />
                </div>
            </div>

            <div class="card">
                <div class="card-header">
                    <ul class="nav nav-tabs card-header-tabs" role="tablist" data-hash-tabs>
                        @foreach ([
                            'products' => ['Products', $supplier->products->count()],
                            'invoices' => ['Invoices', $supplier->payables->count()],
                            'payments' => ['Payments', $supplier->payments->count()],
                            'purchases' => ['Purchase history', $supplier->purchases->count()],
                        ] as $tab => [$label, $count])
                            <li class="nav-item" role="presentation">
                                <button @class(['nav-link', 'active' => $loop->first]) id="tab-{{ $tab }}" data-bs-toggle="tab" data-bs-target="#pane-{{ $tab }}"
                                    type="button" role="tab" aria-controls="pane-{{ $tab }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">
                                    {{ $label }} <span class="badge text-bg-light border ms-1">{{ $count }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <div class="tab-content">
                    {{-- Products --}}
                    <div class="tab-pane fade show active" id="pane-products" role="tabpanel" aria-labelledby="tab-products" tabindex="0">
                        <div class="d-flex justify-content-between align-items-center gap-2 px-3 py-2 border-bottom">
                            <span class="small text-secondary">Purchase cost per unit, compared with other suppliers of the same product.</span>
                            <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" data-bs-toggle="modal" data-bs-target="#add-product" @disabled($inactive)>
                                <i class="bi bi-plus-lg"></i> Add product
                            </button>
                        </div>
                        <x-data-table>
                            <x-slot:head>
                                <th>Product</th>
                                <th class="ona-num">Cost</th>
                                <th>Compared with others</th>
                                <th>Last purchased</th>
                                <th class="text-end position-relative"><span class="visually-hidden">Actions</span></th>
                            </x-slot:head>
                            @forelse ($supplier->products as $product)
                                <tr>
                                    <td style="min-width: 220px">{{ $product->product }}<div class="small text-secondary">{{ $product->sku }} &middot; {{ $product->category }} &middot; per {{ $product->unit }}</div></td>
                                    <td class="ona-num">@money($product->cost)</td>
                                    <td class="text-nowrap">
                                        @if ($product->supplier_count === 1)
                                            <x-status-badge label="Only supplier" variant="secondary" />
                                        @elseif ($product->is_lowest)
                                            <x-status-badge label="Lowest cost" variant="success" />
                                        @elseif ($product->difference <= 0)
                                            <span class="small text-secondary">Supplier inactive</span>
                                        @else
                                            <span class="small text-danger">+@money($product->difference) vs lowest</span>
                                        @endif
                                    </td>
                                    <td class="small text-nowrap">
                                        @if ($product->quoted_on)
                                            <span class="text-secondary">Quote, @date($product->quoted_on)</span>
                                        @endif
                                        @if ($product->last_purchased)
                                            <div>@date($product->last_purchased)</div>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button type="button" class="btn btn-sm btn-light" aria-label="Edit cost of {{ $product->product }}"
                                            data-edit-cost="{{ json_encode(['action' => route('suppliers.products.update', [$supplier->id, $product->product_id]), 'product' => $product->product, 'cost' => $product->cost]) }}">
                                            <i class="bi bi-pencil"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-light text-danger" aria-label="Remove {{ $product->product }}"
                                            data-confirm-action="{{ route('suppliers.products.destroy', [$supplier->id, $product->product_id]) }}" data-confirm-method="DELETE"
                                            data-confirm-title="Remove product from supplier?"
                                            data-confirm-message="{{ $product->product }} will no longer be listed under {{ $supplier->name }}. Past purchase orders are not affected."
                                            data-confirm-button="Remove" data-confirm-variant="danger">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><x-empty-state icon="box-seam" title="No products linked">Add the products this supplier sells and their purchase cost.</x-empty-state></td></tr>
                            @endforelse
                        </x-data-table>
                    </div>

                    {{-- Invoices --}}
                    <div class="tab-pane fade" id="pane-invoices" role="tabpanel" aria-labelledby="tab-invoices" tabindex="0">
                        <x-data-table>
                            <x-slot:head>
                                <th>Invoice</th>
                                <th>Due</th>
                                <th class="ona-num">Amount</th>
                                <th class="ona-num">Balance</th>
                                <th>Status</th>
                            </x-slot:head>
                            @forelse ($supplier->payables as $payable)
                                <tr>
                                    <td><a href="{{ route('suppliers.payables.show', $payable->id) }}" class="fw-semibold">{{ $payable->invoice }}</a><div class="small text-secondary">@date($payable->invoice_date) &middot; {{ $payable->delivery_ref }}</div></td>
                                    <td>@date($payable->due_date)<div>@include('suppliers._due', ['payable' => $payable])</div></td>
                                    <td class="ona-num">@money($payable->amount)</td>
                                    <td class="ona-num fw-semibold">@money($payable->balance)</td>
                                    <td><x-status-badge :status="$payable->status" /></td>
                                </tr>
                            @empty
                                <tr><td colspan="5"><x-empty-state icon="receipt" title="No invoices">Invoices appear here after a delivery from this supplier is accepted.</x-empty-state></td></tr>
                            @endforelse
                        </x-data-table>
                    </div>

                    {{-- Payments --}}
                    <div class="tab-pane fade" id="pane-payments" role="tabpanel" aria-labelledby="tab-payments" tabindex="0">
                        @include('suppliers.payables._payments-table', ['payments' => $supplier->payments, 'showInvoice' => true, 'actions' => false])
                    </div>

                    {{-- Purchase history (owned by Purchasing) --}}
                    <div class="tab-pane fade" id="pane-purchases" role="tabpanel" aria-labelledby="tab-purchases" tabindex="0">
                        <x-data-table>
                            <x-slot:head>
                                <th>Purchase order</th>
                                <th>Date</th>
                                <th class="ona-num">Accepted</th>
                                <th class="ona-num">Rejected</th>
                                <th class="ona-num">Amount</th>
                                <th>Status</th>
                            </x-slot:head>
                            @forelse ($supplier->purchases as $purchase)
                                <tr>
                                    <td><a href="{{ route('purchasing.orders.show', $purchase->order_id) }}" class="fw-semibold">{{ $purchase->po_ref }}</a><div class="small text-secondary">{{ $purchase->reference ?? 'Not delivered yet' }}</div></td>
                                    <td>@date($purchase->date)</td>
                                    <td class="ona-num">{{ $purchase->accepted }}</td>
                                    <td class="ona-num">@if ($purchase->rejected)<span class="text-danger">{{ $purchase->rejected }}</span>@else<span class="text-secondary">0</span>@endif</td>
                                    <td class="ona-num">@money($purchase->amount)</td>
                                    <td><x-status-badge :label="$purchase->status" :variant="$purchase->variant" /></td>
                                </tr>
                            @empty
                                <tr><td colspan="6"><x-empty-state icon="cart" title="No purchases yet">Purchase orders to this supplier will be listed here.</x-empty-state></td></tr>
                            @endforelse
                        </x-data-table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
@endsection

@push('modals')
    <x-modal id="add-product" title="Add product to {{ $supplier->name }}">
        <form method="POST" action="{{ route('suppliers.products.store', $supplier->id) }}" id="add-product-form" novalidate>
            @csrf
            <input type="hidden" name="_modal" value="add-product">
            @if ($productOptions)
                <x-form.select name="product_id" id="add-product-id" label="Product" :options="$productOptions" placeholder="Select a product…" required
                    help="Products this supplier already sells are not listed; edit their cost instead." />
                <x-form.input name="cost" id="add-product-cost" label="Purchase cost per unit" type="number" step="0.01" min="0.01" :prepend="config('okaynauto.currency.symbol')" required />
            @else
                <p class="mb-0">{{ $supplier->name }} already sells every product in the catalog. Edit a product's cost from the Products tab instead.</p>
            @endif
        </form>
        <x-slot:footer>
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="add-product-form" class="btn btn-primary" @disabled(! $productOptions)>Add product</button>
        </x-slot:footer>
    </x-modal>

    <x-modal id="edit-cost" title="Edit purchase cost">
        <form method="POST" action="{{ old('_edit_action', '#') }}" id="edit-cost-form" novalidate>
            @csrf
            @method('PUT')
            <input type="hidden" name="_modal" value="edit-cost">
            <input type="hidden" name="_edit_action" value="{{ old('_edit_action') }}" data-edit-cost-field="action">
            <input type="hidden" name="_edit_product" value="{{ old('_edit_product') }}" data-edit-cost-field="product-input">
            <p class="fw-semibold mb-3" data-edit-cost-field="product">{{ old('_edit_product') }}</p>
            <x-form.input name="new_cost" id="edit-cost-value" label="Purchase cost per unit" type="number" step="0.01" min="0.01" :prepend="config('okaynauto.currency.symbol')" required
                help="Used for new purchase orders. Past orders keep their cost." />
        </form>
        <x-slot:footer>
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="edit-cost-form" class="btn btn-primary">Save cost</button>
        </x-slot:footer>
    </x-modal>
@endpush

@push('scripts')
    @vite('resources/js/pages/suppliers.js')
@endpush
