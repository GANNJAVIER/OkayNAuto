{{--
    One supplier row on the product form: a dropdown of the existing suppliers.
    Needs $i (row number, null in the <template> for new rows), $selected
    (supplier id or null) and $supplierOptions. Blank rows are ignored on save.
--}}
@php($error = $i !== null ? $errors->first("suppliers.$i") : null)
<div class="d-flex gap-2 align-items-start mb-2" data-supplier-row>
    <div class="flex-grow-1">
        <select name="suppliers[]" aria-label="Supplier" @class(['form-select', 'is-invalid' => (bool) $error])>
            <option value="">Select a supplier…</option>
            @foreach ($supplierOptions as $id => $name)
                <option value="{{ $id }}" @selected((string) $selected === (string) $id)>{{ $name }}</option>
            @endforeach
        </select>
        @if ($error)<div class="invalid-feedback">{{ $error }}</div>@endif
    </div>
    <button type="button" class="btn btn-light" data-supplier-remove aria-label="Remove this supplier">
        <i class="bi bi-x-lg"></i>
    </button>
</div>
