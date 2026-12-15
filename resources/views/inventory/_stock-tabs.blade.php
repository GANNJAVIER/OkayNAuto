{{--
    Stock Movements and Physical counts are one menu item (client decision,
    Dec 2026): these tabs switch between the two lists. A count's variances
    are posted as stock movements, so both show how stock changed.
--}}
<ul class="nav nav-tabs mb-3" aria-label="Stock">
    <li class="nav-item">
        <a @class(['nav-link', 'active' => request()->routeIs('inventory.movements.*')]) href="{{ route('inventory.movements.index') }}"
            @if (request()->routeIs('inventory.movements.*')) aria-current="page" @endif>
            <i class="bi bi-arrow-left-right me-1"></i> Movements
        </a>
    </li>
    <li class="nav-item">
        <a @class(['nav-link', 'active' => request()->routeIs('inventory.counts.*')]) href="{{ route('inventory.counts.index') }}"
            @if (request()->routeIs('inventory.counts.*')) aria-current="page" @endif>
            <i class="bi bi-clipboard-check me-1"></i> Physical counts
        </a>
    </li>
</ul>
