{{--
    Phase 1 only: lets reviewers switch a list page between its normal state
    and the states in $states (default: empty and error), via ?preview=…
    Pair it with partials.load-error. Remove in phase 2.
--}}
@php
    $labels = ['empty' => 'No records', 'error' => 'Loading error'];
    $options = ['' => 'With records'] + array_intersect_key($labels, array_flip($states ?? ['empty', 'error']));
    $current = (string) request('preview');
@endphp
<div class="dropdown d-print-none">
    <button class="btn btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
        <i class="bi bi-eye"></i> Preview state
    </button>
    <ul class="dropdown-menu dropdown-menu-end">
        <li><h6 class="dropdown-header">Sample data only</h6></li>
        @foreach ($options as $state => $label)
            <li>
                <a @class(['dropdown-item', 'active' => $current === (string) $state])
                    href="{{ request()->fullUrlWithQuery(['preview' => $state ?: null]) }}">{{ $label }}</a>
            </li>
        @endforeach
    </ul>
</div>
