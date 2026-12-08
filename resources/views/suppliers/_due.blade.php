{{-- Due-date indicator for a payable: @include('suppliers._due', ['payable' => $payable]) --}}
@if ($payable->balance <= 0)
    <span class="small text-success"><i class="bi bi-check2-circle"></i> Settled</span>
@elseif ($payable->days_left < 0)
    <span class="small text-danger fw-semibold"><i class="bi bi-exclamation-circle"></i> {{ abs($payable->days_left) }} {{ \Illuminate\Support\Str::plural('day', abs($payable->days_left)) }} overdue</span>
@elseif ($payable->days_left === 0)
    <span class="small text-warning-emphasis fw-semibold"><i class="bi bi-alarm"></i> Due today</span>
@elseif ($payable->due_soon)
    <span class="small text-warning-emphasis fw-semibold"><i class="bi bi-alarm"></i> Due in {{ $payable->days_left }} {{ \Illuminate\Support\Str::plural('day', $payable->days_left) }}</span>
@else
    <span class="small text-secondary">Due in {{ $payable->days_left }} days</span>
@endif
