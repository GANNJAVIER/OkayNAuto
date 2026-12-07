{{-- <x-form.textarea name="notes" label="Notes" rows="3" /> --}}
@props(['name', 'label' => null, 'value' => null, 'help' => null])

@php($id = $attributes->get('id', $name))

<div class="mb-3">
    @if ($label)
        <label for="{{ $id }}" class="form-label">{{ $label }}@if ($attributes->has('required'))<span class="text-danger">*</span>@endif</label>
    @endif
    <textarea id="{{ $id }}" name="{{ $name }}" {{ $attributes->except('id')->merge(['rows' => 3])->class(['form-control', 'is-invalid' => $errors->has($name)]) }}>{{ old($name, $value) }}</textarea>
    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
    @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
