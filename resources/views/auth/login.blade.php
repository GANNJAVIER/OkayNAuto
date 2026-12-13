@extends('layouts.guest')

@section('title', 'Sign in')

@section('content')
    <main class="container-fluid p-0">
        <div class="row g-0 min-vh-100">
            <aside class="col-md-5 ona-auth__brand d-flex flex-row flex-md-column justify-content-between align-items-center align-items-md-start p-3 p-md-5">
                <img src="{{ asset('images/logo.png') }}" alt="{{ config('app.name') }}" class="ona-auth__logo">
                <div class="d-none d-md-block">
                    <h1>Auto Supply &amp; General Merchandise</h1>
                    <p>Management System</p>
                    <x-car-art class="ona-auth__car" />
                </div>
                <span class="ona-status"><span class="ona-status__dot"></span>{{ config('okaynauto.store.branch') }}</span>
            </aside>

            <section class="col-md-7 d-flex flex-column align-items-center justify-content-center px-4 py-5">
                <form class="ona-auth__form w-100 my-auto" action="{{ route('login.store') }}" method="POST">
                    @csrf
                    <h2 class="fw-bold mb-2">Sign in</h2>
                    <p class="text-secondary mb-4">Welcome back. Enter your account details to continue.</p>

                    @include('partials.flash')

                    <div class="mb-3">
                        <label for="username" class="form-label">Username</label>
                        <input id="username" name="username" type="text" value="{{ old('username') }}"
                            class="form-control @error('username') is-invalid @enderror"
                            autocomplete="username" autofocus required>
                    </div>

                    <div class="mb-4">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <input id="password" name="password" type="password" class="form-control @error('password') is-invalid @enderror"
                                autocomplete="current-password" required>
                            <button type="button" class="btn btn-outline-secondary" data-password-toggle="#password" aria-label="Show password">Show</button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Sign in</button>

                    {{-- Development only: the sample accounts from the seeders. Never shown on the store computer (APP_ENV=production). --}}
                    @env('local')
                        <p class="small text-secondary mt-3 mb-0">
                            Sample data: sign in as <strong class="text-body">owner</strong>, <strong class="text-body">maricel</strong> (cashier) or
                            <strong class="text-body">ana.reyes</strong> (inventory/billing) with the password
                            <strong class="text-body">{{ \Database\Seeders\DatabaseSeeder::SAMPLE_PASSWORD }}</strong>.
                        </p>
                    @endenv
                </form>

                <footer class="ona-auth__foot mt-4">&copy; {{ date('Y') }} {{ config('okaynauto.developer') }}</footer>
            </section>
        </div>
    </main>
@endsection
