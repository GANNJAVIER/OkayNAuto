{{--
    Phase 1 only: lets reviewers switch a list page between its normal,
    empty and error states (?preview=empty|error). Remove in phase 2.
--}}
@php($current = request('preview'))
<div class="dropdown d-print-none">
    <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-eye"></i> Preview state
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        <li><h6 class="dropdown-header">Sample data only</h6></li>
        @foreach ([null => 'With records', 'empty' => 'No records', 'error' => 'Loading error'] as $state => $label)
            <li>
                <a @class(['dropdown-item', 'active' => $current == $state])
                    href="{{ request()->fullUrlWithQuery(['preview' => $state ?: null]) }}">{{ $label }}</a>
            </li>
        @endforeach
    </ul>
</div>
