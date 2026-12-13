{{-- A page or action the signed-in role may not use (Roles & Permissions). --}}
@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')

@section('title', 'No access')

@section('content')
    <div class="text-center py-5 mx-auto" style="max-width: 32rem">
        <span class="ona-tile ona-tile--gray mb-3 mx-auto" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
        <h1 class="h4">You don't have access to this page</h1>
        <p class="text-secondary">
            @auth
                Your role, <strong class="text-body">{{ auth()->user()->role->label() }}</strong>, cannot open this page or do this action.
                If you need it for your work, ask the owner: they can change what each role may do in Roles &amp; Permissions.
            @else
                Sign in to continue.
            @endauth
        </p>
        <a href="{{ auth()->check() ? route('dashboard') : route('login') }}" class="btn btn-primary">
            <i class="bi bi-arrow-left"></i> {{ auth()->check() ? 'Back to the dashboard' : 'Sign in' }}
        </a>
    </div>
@endsection
