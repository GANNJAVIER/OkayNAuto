{{-- Rendered by App\View\Components\Sidebar. Menu items come from App\Support\Navigation. --}}
<aside class="ona-sidebar offcanvas-lg offcanvas-start" id="ona-sidebar" tabindex="-1" aria-label="Main navigation">
    <div class="ona-sidebar__brand">
        <a href="{{ route('dashboard') }}"><img src="{{ asset('images/logo.png') }}" alt="{{ config('app.name') }}"></a>
        <button type="button" class="btn-close btn-close-white ms-auto d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#ona-sidebar" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body">
        <ul class="ona-nav">
            @foreach ($modules as $module)
                @php($active = $isActive($module['active']))
                <li>
                    @isset($module['children'])
                        @php($collapseId = 'nav-'.\Illuminate\Support\Str::slug($module['label']))
                        <button type="button" class="ona-nav__link {{ $active ? 'active' : '' }}"
                            data-bs-toggle="collapse" data-bs-target="#{{ $collapseId }}"
                            aria-expanded="{{ $active ? 'true' : 'false' }}" aria-controls="{{ $collapseId }}">
                            <span class="ona-tile ona-tile--sm ona-tile--{{ $module['tint'] ?? 'gray' }}" aria-hidden="true"><i class="bi bi-{{ $module['icon'] }}"></i></span>
                            <span>{{ $module['label'] }}</span>
                            <i class="bi bi-chevron-right ona-nav__chevron"></i>
                        </button>
                        <div class="collapse {{ $active ? 'show' : '' }}" id="{{ $collapseId }}">
                            <ul class="ona-nav__sub">
                                @foreach ($module['children'] as $child)
                                    <li>
                                        <a href="{{ route($child['route'], $child['params'] ?? []) }}" class="{{ $isActive($child['active'], $child['params'] ?? []) ? 'active' : '' }}">
                                            {{ $child['label'] }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @else
                        <a href="{{ route($module['route']) }}" class="ona-nav__link {{ $active ? 'active' : '' }}">
                            <span class="ona-tile ona-tile--sm ona-tile--{{ $module['tint'] ?? 'gray' }}" aria-hidden="true"><i class="bi bi-{{ $module['icon'] }}"></i></span>
                            <span>{{ $module['label'] }}</span>
                        </a>
                    @endisset
                </li>
            @endforeach
        </ul>

        <div class="ona-sidebar__footer">
            <span class="ona-status"><span class="ona-status__dot"></span>{{ config('okaynauto.store.branch') }}</span>
        </div>
    </div>
</aside>
