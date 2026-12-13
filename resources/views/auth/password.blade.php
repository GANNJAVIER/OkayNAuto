@extends('layouts.guest')

@section('title', 'Change your password')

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
                <form class="ona-auth__form w-100 my-auto" action="{{ route('account.password.update') }}" method="POST" novalidate>
                    @csrf
                    @method('PUT')
                    <h2 class="fw-bold mb-2">Change your password</h2>
                    <p class="text-secondary mb-4">
                        @if ($mustChange)
                            Hi {{ $currentUser->name }}. You signed in with a temporary password; choose your own before you continue.
                        @else
                            Choose a new password for {{ '@'.$currentUser->username }}.
                        @endif
                    </p>

                    @include('partials.flash')

                    <x-form.input name="current_password" type="password" :label="$mustChange ? 'Temporary password' : 'Current password'"
                        autocomplete="current-password" required />
                    <x-form.input name="password" type="password" label="New password" autocomplete="new-password" required
                        :help="'At least '.$minLength.' characters. Don\'t share it with anyone.'" />
                    <x-form.input name="password_confirmation" type="password" label="Type the new password again" autocomplete="new-password" required />

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold mt-2">Save password</button>
                </form>

                <form method="POST" action="{{ route('logout') }}" class="mt-3">
                    @csrf
                    <button type="submit" class="btn btn-link btn-sm text-secondary">Sign out instead</button>
                </form>

                <footer class="ona-auth__foot mt-4">&copy; {{ date('Y') }} {{ config('okaynauto.developer') }}</footer>
            </section>
        </div>
    </main>
@endsection
