@extends('layouts.app')

@section('title', 'Add user')

@section('content')
    <x-page-header title="Add user" subtitle="Fields marked * are required."
        :breadcrumbs="['Administration' => null, 'Users' => route('admin.users.index'), 'Add user' => null]" />

    <form method="POST" action="{{ route('admin.users.store') }}" novalidate>
        @csrf
        @include('admin.users._form', ['user' => null])
    </form>
@endsection

@push('scripts')
    @vite('resources/js/pages/admin.js')
@endpush
