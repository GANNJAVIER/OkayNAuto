{{-- Shown when a list cannot be loaded. $what: e.g. "suppliers" --}}
<x-card>
    <div class="ona-empty">
        <i class="bi bi-exclamation-octagon text-danger"></i>
        <p class="fw-semibold mt-2 mb-1 text-body">We couldn't load the {{ $what }}</p>
        <div class="small mb-3">Check that the database server is running, then try again. Nothing you entered was lost.</div>
        <a href="{{ request()->fullUrlWithQuery(['preview' => null]) }}" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-arrow-clockwise"></i> Try again
        </a>
    </div>
</x-card>
