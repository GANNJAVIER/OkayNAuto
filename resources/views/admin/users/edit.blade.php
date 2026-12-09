@extends('layouts.app')

@section('title', 'Edit '.$user->name)

@section('content')
    <x-page-header :title="'Edit '.$user->name" :subtitle="'@'.$user->username.' · Fields marked * are required. Passwords are changed with Reset password.'"
        :breadcrumbs="['Administration' => null, 'Users' => route('admin.users.index'), $user->name => route('admin.users.show', $user->id), 'Edit' => null]" />

    <form method="POST" action="{{ route('admin.users.update', $user->id) }}" novalidate>
        @csrf
        @method('PUT')
        @include('admin.users._form', ['user' => $user, 'roleLocked' => $roleLocked])
    </form>
@endsection

@push('scripts')
    @vite('resources/js/pages/admin.js')
@endpush
