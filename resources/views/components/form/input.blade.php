{{-- <x-form.input name="name" label="Product name" required /> --}}
@props(['name', 'label' => null, 'type' => 'text', 'value' => null, 'help' => null, 'prepend' => null])

@php($id = $attributes->get('id', $name))

<div class="mb-3">
    @if ($label)
        <label for="{{ $id }}" class="form-label">{{ $label }}@if ($attributes->has('required'))<span class="text-danger">*</span>@endif</label>
    @endif
    <div @class(['input-group' => $prepend])>
        @if ($prepend)<span class="input-group-text">{{ $prepend }}</span>@endif
        <input type="{{ $type }}" id="{{ $id }}" name="{{ $name }}" value="{{ old($name, $value) }}"
            {{ $attributes->except('id')->class(['form-control', 'is-invalid' => $errors->has($name)]) }}>
        @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
