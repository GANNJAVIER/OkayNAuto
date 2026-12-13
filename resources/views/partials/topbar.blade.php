<header class="ona-topbar">
    <button class="btn btn-light d-lg-none" type="button" data-bs-toggle="offcanvas"
        data-bs-target="#ona-sidebar" aria-controls="ona-sidebar" aria-label="Open menu">
        <i class="bi bi-list"></i>
    </button>

    @canopen('inventory.products.index')
    <form class="d-none d-md-block flex-grow-1" style="max-width: 420px" role="search" action="{{ route('inventory.products.index') }}">
        <div class="input-group">
            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
            <input type="search" name="q" class="form-control border-start-0" placeholder="Search products, part numbers…" aria-label="Search products">
        </div>
    </form>
    @endcanopen

    <div class="ms-auto d-flex align-items-center gap-2">
        @canopen('sales.create')
            <a href="{{ route('sales.create') }}" class="btn btn-primary btn-sm d-none d-sm-inline-flex align-items-center gap-1">
                <i class="bi bi-plus-lg"></i> New Sale
            </a>
        @endcanopen

        <div class="dropdown">
            <button class="btn btn-link text-decoration-none text-body d-flex align-items-center gap-2" data-bs-toggle="dropdown" aria-expanded="false">
                <span class="ona-avatar">{{ \Illuminate\Support\Str::of($currentUser->name)->explode(' ')->filter()->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->implode('') }}</span>
                <span class="d-none d-md-block text-start lh-sm">
                    <span class="d-block fw-semibold small">{{ $currentUser->name }}</span>
                    <span class="d-block text-secondary" style="font-size: .75rem">{{ $currentUser->role->label() }}</span>
                </span>
            </button>
            <ul class="dropdown-menu dropdown-menu-end">
                @canopen('admin.settings.index')
                    <li><a class="dropdown-item" href="{{ route('admin.settings.index') }}"><i class="bi bi-gear me-2"></i>Settings</a></li>
                @endcanopen
                <li><a class="dropdown-item" href="{{ route('account.password.edit') }}"><i class="bi bi-key me-2"></i>Change password</a></li>
                <li><hr class="dropdown-divider"></li>
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="dropdown-item"><i class="bi bi-box-arrow-right me-2"></i>Sign out</button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</header>
