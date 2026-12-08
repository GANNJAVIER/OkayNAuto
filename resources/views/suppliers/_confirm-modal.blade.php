{{--
    One confirmation dialog per page, filled in by resources/js/pages/suppliers.js
    from the button that opens it:

    <button type="button" data-confirm-action="{{ route(…) }}" data-confirm-method="PATCH"
        data-confirm-title="Deactivate supplier?" data-confirm-message="…"
        data-confirm-button="Deactivate" data-confirm-variant="danger" data-confirm-reason>
--}}
<x-modal id="supplier-confirm" title="Are you sure?">
    <form method="POST" action="#" id="supplier-confirm-form">
        @csrf
        <input type="hidden" name="_method" value="POST" data-confirm-field="method">
        <input type="hidden" name="_modal" value="supplier-confirm">
        <input type="hidden" name="_confirm_action" value="{{ old('_confirm_action') }}" data-confirm-field="action-input">
        <div class="d-flex gap-3">
            <span class="ona-stat__icon bg-danger-subtle text-danger flex-shrink-0" data-confirm-field="icon"><i class="bi bi-exclamation-triangle"></i></span>
            <p class="mb-3" data-confirm-field="message">This cannot be undone.</p>
        </div>
        <div data-confirm-field="reason" hidden>
            <x-form.textarea name="reason" id="confirm-reason" label="Reason" rows="2" placeholder="Why is this being done? It is kept in the audit trail." />
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" form="supplier-confirm-form" class="btn btn-danger" data-confirm-field="button">Confirm</button>
    </x-slot:footer>
</x-modal>
