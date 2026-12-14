<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@hasSection('title')@yield('title') | @endif{{ config('app.name') }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/logo.png') }}">
    @vite(['resources/scss/app.scss', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
    @include('partials.page-loader')

    <div class="ona-shell">
        <x-sidebar />

        <div class="ona-main">
            @include('partials.topbar')

            <main class="ona-content">
                @include('partials.flash')
                @yield('content')
            </main>

            <footer class="ona-footer d-print-none">
                &copy; {{ date('Y') }} {{ config('okaynauto.store.name') }} &middot; {{ config('app.name') }}
            </footer>
        </div>
    </div>

    @include('partials.confirm-modal')
    @stack('modals')
    @stack('scripts')
</body>
</html>
