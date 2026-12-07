@extends('layouts.app')

@section('title', 'Reports')

@section('content')
    <x-page-header title="Reports" subtitle="Consolidated inventory, purchasing, sales, billing and payment reports. Print, PDF and Excel exports." />

    <div class="row g-3">
        @foreach ($categories as $key => $category)
            <div class="col-md-6 col-xl-4">
                <a href="{{ route('reports.show', $key) }}" class="card h-100 text-decoration-none text-body">
                    <div class="card-body">
                        <div class="ona-stat mb-3">
                            <span class="ona-stat__icon bg-primary-subtle text-primary"><i class="bi bi-{{ $category['icon'] }}"></i></span>
                            <div>
                                <div class="fw-semibold">{{ $category['label'] }}</div>
                                <div class="small text-secondary">{{ $category['description'] }}</div>
                            </div>
                        </div>
                        <div class="d-flex flex-wrap gap-1">
                            @foreach ($category['reports'] as $report)
                                <span class="badge bg-light text-body border fw-normal">{{ $report }}</span>
                            @endforeach
                        </div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>
@endsection
