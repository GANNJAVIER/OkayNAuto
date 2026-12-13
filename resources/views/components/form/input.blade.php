{{-- <x-form.input name="name" label="Product name" required /> --}}
{{-- modal: when two modals on one page share a field name, only the one that was submitted shows its old value and error. --}}
@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'help' => null, 'prepend' => null, 'modal' => null])

@php($id = $attributes->get('id', $name))
@php($mine = $modal === null || old('_modal') === $modal)
@php($error = $mine ? $errors->first($name) : null)

<div class="mb-3">
    @if ($label)
        <label for="{{ $id }}" class="form-label">{{ $label }}@if ($attributes->has('required'))<span class="text-danger">*</span>@endif</label>
    @endif
    <div @class(['input-group' => $prepend])>
        @if ($prepend)<span class="input-group-text">{{ $prepend }}</span>@endif
        <input type="{{ $type }}" id="{{ $id }}" name="{{ $name }}" value="{{ $mine ? old($name, $value) : $value }}"
            {{ $attributes->except('id')->class(['form-control', 'is-invalid' => (bool) $error]) }}>
        @if ($error)<div class="invalid-feedback">{{ $error }}</div>@endif
    </div>
    @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
