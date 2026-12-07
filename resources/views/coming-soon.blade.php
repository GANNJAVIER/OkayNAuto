{{--
    Placeholder for screens owned by other module teams.
    Rendered by the Route::view() placeholders in routes/modules/*.php with:
      $module - module name shown in the breadcrumb (e.g. "Inventory")
      $page   - page title (e.g. "Products")
--}}
@extends('layouts.app')

@section('title', $page)

@section('content')
    <x-page-header :title="$page" :breadcrumbs="[$module => null, $page => null]" />

    <x-card>
        <x-empty-state icon="tools" title="This screen is not built yet">
            The {{ $module }} module is being built by its own team.
            Replace this placeholder by pointing the route in
            <code>routes/modules/{{ \Illuminate\Support\Str::before(request()->route()->getName(), '.') }}.php</code> to the real controller.
        </x-empty-state>
    </x-card>
@endsection
