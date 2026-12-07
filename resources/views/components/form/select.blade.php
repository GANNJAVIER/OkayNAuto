{{-- <x-form.select name="category_id" label="Category" :options="[1 => 'Filters']" placeholder="Select…" /> --}}
@props(['name', 'label' => null, 'options' => [], 'selected' => null, 'placeholder' => null, 'help' => null])

@php($id = $attributes->get('id', $name))
@php($current = (string) old($name, $selected))

<div class="mb-3">
    @if ($label)
        <label for="{{ $id }}" class="form-label">{{ $label }}@if ($attributes->has('required'))<span class="text-danger">*</span>@endif</label>
    @endif
    <select id="{{ $id }}" name="{{ $name }}" {{ $attributes->except('id')->class(['form-select', 'is-invalid' => $errors->has($name)]) }}>
        @if ($placeholder)<option value="">{{ $placeholder }}</option>@endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}" @selected($current === (string) $value)>{{ $text }}</option>
        @endforeach
    </select>
    @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
    @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
