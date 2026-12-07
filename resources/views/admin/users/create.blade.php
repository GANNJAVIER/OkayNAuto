@extends('layouts.app')

@section('title', 'Add user')

@section('content')
    <x-page-header title="Add user" :breadcrumbs="['Administration' => null, 'Users' => route('admin.users.index'), 'Add' => null]" />

    <form method="POST" action="{{ route('admin.users.store') }}" style="max-width: 640px">
        @csrf
        <x-card>
            <x-form.input name="name" label="Full name" required />
            <x-form.input name="username" label="Username" required autocomplete="off" />
            <x-form.select name="role" label="Role" required :options="collect($roles)->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all()" />
            <div class="row">
                <div class="col-md-6"><x-form.input name="password" label="Password" type="password" required autocomplete="new-password" /></div>
                <div class="col-md-6"><x-form.input name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" /></div>
            </div>
            <x-slot:footer>
                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('admin.users.index') }}" class="btn btn-light">Cancel</a>
                    <button class="btn btn-primary">Create user</button>
                </div>
            </x-slot:footer>
        </x-card>
    </form>
@endsection
