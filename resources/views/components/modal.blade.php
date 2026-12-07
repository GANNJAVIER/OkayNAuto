{{--
    <x-modal id="add-category" title="Add category">
        …body…
        <x-slot:footer>…buttons…</x-slot:footer>
    </x-modal>
    Open with: data-bs-toggle="modal" data-bs-target="#add-category"
--}}
@props(['id', 'title', 'size' => null])

<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}-label" aria-hidden="true">
    <div @class(['modal-dialog modal-dialog-centered', "modal-{$size}" => $size])>
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title fs-5" id="{{ $id }}-label">{{ $title }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">{{ $slot }}</div>
            @isset($footer)
                <div class="modal-footer">{{ $footer }}</div>
            @endisset
        </div>
    </div>
</div>
