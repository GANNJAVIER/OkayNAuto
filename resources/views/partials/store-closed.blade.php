{{-- On the pages that record a transaction: the shop is closed, so saving will be refused (EnsureStoreOpen). --}}
@if (config('okaynauto.store_hours.enforced') && ! \App\Support\StoreHours::isOpen())
    <div class="alert alert-warning d-flex align-items-center gap-2" role="alert">
        <i class="bi bi-clock"></i>
        <div>{{ \App\Support\StoreHours::closedMessage() }}</div>
    </div>
@endif
