{{--
    One confirmation dialog per Administration page, filled in by resources/js/pages/admin.js
    from the button that opens it:

    <button type="button" data-confirm-action="{{ route(…) }}" data-confirm-method="PATCH"
        data-confirm-title="Deactivate user?" data-confirm-message="…"
        data-confirm-button="Deactivate" data-confirm-variant="danger"
        data-confirm-reason             (asks for a reason, kept in the audit trail)
        data-confirm-phrase="RESTORE">  (the button stays disabled until the word is typed)
--}}
<x-modal id="admin-confirm" title="Are you sure?">
    <form method="POST" action="{{ old('_confirm_action', '#') }}" id="admin-confirm-form">
        @csrf
        <input type="hidden" name="_method" value="POST" data-confirm-field="method">
        <input type="hidden" name="_modal" value="admin-confirm">
        <input type="hidden" name="_confirm_action" value="{{ old('_confirm_action') }}" data-confirm-field="action-input">
        <div class="d-flex gap-3">
            <span class="ona-stat__icon bg-danger-subtle text-danger flex-shrink-0" data-confirm-field="icon"><i class="bi bi-exclamation-triangle"></i></span>
            <p class="mb-3" data-confirm-field="message">This cannot be undone.</p>
        </div>
        <div data-confirm-field="reason" hidden>
            <x-form.textarea name="reason" id="confirm-reason" label="Reason" rows="2" placeholder="Why is this being done? It is kept in the audit trail." />
        </div>
        <div data-confirm-field="phrase" hidden>
            <x-form.input name="confirmation" id="confirm-phrase" label="Type the word below to confirm" autocomplete="off" spellcheck="false"
                help="This makes sure the action is not done by mistake." />
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" form="admin-confirm-form" class="btn btn-danger" data-confirm-field="button">Confirm</button>
    </x-slot:footer>
</x-modal>
