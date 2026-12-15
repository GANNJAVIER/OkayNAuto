@extends('layouts.app')

@section('title', $supplier->name)

@php
    $inactive = $supplier->status === \App\Enums\SupplierStatus::Inactive;
    $openPayables = $supplier->payables->where('balance', '>', 0);
    $overdueCount = $openPayables->where('status', \App\Enums\BalanceStatus::Overdue)->count();
@endphp

@section('content')
    <x-page-header :title="$supplier->name" :breadcrumbs="['Suppliers' => route('suppliers.index'), $supplier->name => null]">
        @canopen('suppliers.edit')
        <a href="{{ route('suppliers.edit', $supplier->id) }}" class="btn btn-outline-secondary"><i class="bi bi-pencil"></i> Edit</a>
        @endcanopen
        @unless ($inactive)
            @canopen('purchasing.orders.create')
            <a href="{{ route('purchasing.orders.create', ['supplier' => $supplier->id]) }}" class="btn btn-outline-secondary"><i class="bi bi-cart-plus"></i> New purchase order</a>
            @endcanopen
        @endunless
        @if ($openPayables->isNotEmpty())
            <a href="{{ route('suppliers.payables.index', ['supplier' => $supplier->id, 'status' => 'open']) }}" class="btn btn-primary"><i class="bi bi-cash-coin"></i> Pay invoices</a>
        @endif
        @canopen('suppliers.status')
        <div class="dropdown">
            <button class="btn btn-light" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="More actions"><i class="bi bi-three-dots-vertical"></i></button>
            <ul class="dropdown-menu dropdown-menu-end">
                <li>@include('suppliers._status-action', ['supplier' => $supplier, 'class' => 'dropdown-item'])</li>
            </ul>
        </div>
        @endcanopen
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
                        <div class="text-secondary mt-1">Paid {{ $supplier->payment_term->days() }} days after delivery, by check</div>
                    </dd>
                    <dt class="col-5 text-secondary fw-normal">Phone</dt>
                    <dd class="col-7">{{ $supplier->phone }}</dd>
                    <dt class="col-5 text-secondary fw-normal">Email</dt>
                    <dd class="col-7 text-break">{{ $supplier->email ?: '—' }}</dd>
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
                @canopen('suppliers.edit')
                <x-slot:actions>
                    <a href="{{ route('suppliers.edit', $supplier->id) }}" class="small">Manage</a>
                </x-slot:actions>
                @endcanopen

                @if ($supplier->agents->isEmpty())
                    <x-empty-state icon="person-x" title="No agents recorded">
                        @canopen('suppliers.edit')<a href="{{ route('suppliers.edit', $supplier->id) }}">Add an agent</a> to know who to contact for orders.@else The owner records the agents to contact for orders.@endcanopen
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
                                    @if ($agent->phone)<span><i class="bi bi-telephone text-secondary"></i> {{ $agent->phone }}</span>@endif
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
                            <span class="small text-secondary">Products this supplier sells. Compare suppliers' costs on each product's page.</span>
                            @canopen('suppliers.products.store')
                            <button type="button" class="btn btn-sm btn-outline-primary text-nowrap" data-bs-toggle="modal" data-bs-target="#add-product" @disabled($inactive)>
                                <i class="bi bi-plus-lg"></i> Add product
                            </button>
                            @endcanopen
                        </div>
                        <x-data-table>
                            <x-slot:head>
                                <th>Product</th>
                                <th>Last purchased</th>
                                <th class="text-end position-relative"><span class="visually-hidden">Actions</span></th>
                            </x-slot:head>
                            @forelse ($productPage as $product)
                                <tr>
                                    <td style="min-width: 220px">{{ $product->product }}<div class="small text-secondary">{{ $product->sku }} &middot; {{ $product->category }} &middot; per {{ $product->unit }}</div></td>
                                    <td class="small text-nowrap">
                                        @if ($product->last_purchased)
                                            @date($product->last_purchased)
                                        @else
                                            <span class="text-secondary">Not yet</span>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        @canopen('suppliers.products.destroy')
                                        <button type="button" class="btn btn-sm btn-light text-danger" aria-label="Remove {{ $product->product }}"
                                            data-confirm-action="{{ route('suppliers.products.destroy', [$supplier->id, $product->product_id]) }}" data-confirm-method="DELETE"
                                            data-confirm-title="Remove product from supplier?"
                                            data-confirm-message="{{ $product->product }} will no longer be listed under {{ $supplier->name }}. Past purchase orders are not affected."
                                            data-confirm-button="Remove" data-confirm-variant="danger">
                                            <i class="bi bi-x-lg"></i>
                                        </button>
                                        @endcanopen
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="3"><x-empty-state icon="box-seam" title="No products linked">Add the products this supplier sells here, or choose the supplier on the product form.</x-empty-state></td></tr>
                            @endforelse
                        </x-data-table>
                        <x-pagination :items="$productPage" noun="product" />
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
                            @forelse ($invoicePage as $payable)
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
                        <x-pagination :items="$invoicePage" noun="invoice" />
                    </div>

                    {{-- Payments --}}
                    <div class="tab-pane fade" id="pane-payments" role="tabpanel" aria-labelledby="tab-payments" tabindex="0">
                        @include('suppliers.payables._payments-table', ['payments' => $paymentPage, 'showInvoice' => true, 'actions' => false])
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
                            @forelse ($purchasePage as $purchase)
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
                        <x-pagination :items="$purchasePage" noun="purchase" />
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div hidden data-reopen-modal="{{ old('_modal') }}"></div>
@endsection

@push('modals')
    @canopen('suppliers.products.store')
    <x-modal id="add-product" title="Add product to {{ $supplier->name }}">
        <form method="POST" action="{{ route('suppliers.products.store', $supplier->id) }}" id="add-product-form" novalidate>
            @csrf
            <input type="hidden" name="_modal" value="add-product">
            @if ($productOptions)
                <x-form.select name="product_id" id="add-product-id" label="Product" :options="$productOptions" placeholder="Select a product…" required
                    help="Products this supplier already sells are not listed. No cost is needed: it comes from the supplier's deliveries." />
            @else
                <p class="mb-0">{{ $supplier->name }} already sells every product in the catalog.</p>
            @endif
        </form>
        <x-slot:footer>
            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
            <button type="submit" form="add-product-form" class="btn btn-primary" @disabled(! $productOptions)>Add product</button>
        </x-slot:footer>
    </x-modal>
    @endcanopen
@endpush

@push('scripts')
    @vite('resources/js/pages/suppliers.js')
@endpush
