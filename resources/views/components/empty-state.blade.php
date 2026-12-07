@props(['icon' => 'inbox', 'title' => 'Nothing here yet'])

<div class="ona-empty">
    <i class="bi bi-{{ $icon }}"></i>
    <p class="fw-semibold mt-2 mb-1 text-body">{{ $title }}</p>
    <div class="small">{{ $slot }}</div>
</div>
