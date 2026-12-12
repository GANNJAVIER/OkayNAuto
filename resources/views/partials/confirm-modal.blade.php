{{--
    The one confirmation dialog, in the layout of every page and filled in by
    resources/js/components/confirm-dialog.js. Two ways to use it:

    1. A button that posts to its own action (status changes, voids, deletes):
       <button type="button" data-confirm-action="{{ route(…) }}" data-confirm-method="PATCH"
           data-confirm-title="Deactivate user?" data-confirm-message="…"
           data-confirm-button="Deactivate" data-confirm-variant="danger"
           data-confirm-reason               (asks for a reason, kept in the audit trail)
           data-confirm-phrase="RESTORE">    (the button stays disabled until the word is typed)

    2. A form (or one of its submit buttons) that must be confirmed before it is sent:
       <form … data-confirm="Receive this delivery? …" data-confirm-title="Receive delivery?"
           data-confirm-button="Receive" data-confirm-variant="primary">
       The dialog then submits that form as it is, with the button that was pressed.
--}}
<x-modal id="ona-confirm" title="Are you sure?">
    <form method="POST" action="{{ old('_confirm_action', '#') }}" id="ona-confirm-form">
        @csrf
        <input type="hidden" name="_method" value="POST" data-confirm-field="method">
        <input type="hidden" name="_modal" value="ona-confirm">
        <input type="hidden" name="_confirm_action" value="{{ old('_confirm_action') }}" data-confirm-field="action-input">
        <div class="d-flex gap-3">
            <span class="ona-stat__icon bg-danger-subtle text-danger flex-shrink-0" data-confirm-field="icon"><i class="bi bi-exclamation-triangle"></i></span>
            <p class="mb-3" data-confirm-field="message">This cannot be undone.</p>
        </div>
        @php($ownErrors = old('_modal') === 'ona-confirm')
        <div data-confirm-field="reason" hidden>
            <label for="confirm-reason" class="form-label">Reason</label>
            <textarea name="reason" id="confirm-reason" rows="2" @class(['form-control', 'is-invalid' => $ownErrors && $errors->has('reason')])
                placeholder="Why is this being done? It is kept in the audit trail.">{{ $ownErrors ? old('reason') : '' }}</textarea>
            @if ($ownErrors && $errors->has('reason'))
                <div class="invalid-feedback">{{ $errors->first('reason') }}</div>
            @endif
        </div>
        <div data-confirm-field="phrase" hidden>
            <label for="confirm-phrase" class="form-label">Type the word below to confirm</label>
            <input type="text" name="confirmation" id="confirm-phrase" autocomplete="off" spellcheck="false"
                @class(['form-control', 'is-invalid' => $ownErrors && $errors->has('confirmation')])>
            @if ($ownErrors && $errors->has('confirmation'))
                <div class="invalid-feedback">{{ $errors->first('confirmation') }}</div>
            @endif
            <div class="form-text">This makes sure the action is not done by mistake.</div>
        </div>
    </form>

    <x-slot:footer>
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
        <button type="submit" form="ona-confirm-form" class="btn btn-danger" data-confirm-field="button">Confirm</button>
    </x-slot:footer>
</x-modal>
