{{-- One agent row in the supplier form. $i is the row index (or __INDEX__ in the template). --}}
<div class="row g-2 align-items-end border rounded p-2 mb-2 mx-0" data-agent-row>
    <div class="col-md-3">
        <label class="form-label small mb-1" for="agent-{{ $i }}-name">Name</label>
        <input type="text" id="agent-{{ $i }}-name" name="agents[{{ $i }}][name]" value="{{ $agent['name'] ?? '' }}"
            @class(['form-control form-control-sm', 'is-invalid' => $errors->has("agents.$i.name")]) maxlength="80">
        @error("agents.$i.name")<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-2">
        <label class="form-label small mb-1" for="agent-{{ $i }}-role">Role</label>
        <input type="text" id="agent-{{ $i }}-role" name="agents[{{ $i }}][role]" value="{{ $agent['role'] ?? '' }}" class="form-control form-control-sm" maxlength="60">
    </div>
    <div class="col-md-3">
        <label class="form-label small mb-1" for="agent-{{ $i }}-phone">Phone</label>
        <input type="tel" id="agent-{{ $i }}-phone" name="agents[{{ $i }}][phone]" value="{{ $agent['phone'] ?? '' }}" class="form-control form-control-sm" data-input="phone" inputmode="tel" maxlength="16">
    </div>
    <div class="col-md-2">
        <label class="form-label small mb-1" for="agent-{{ $i }}-messenger">Messenger</label>
        <input type="text" id="agent-{{ $i }}-messenger" name="agents[{{ $i }}][messenger]" value="{{ $agent['messenger'] ?? '' }}" class="form-control form-control-sm" maxlength="80">
    </div>
    <div class="col-md-2 d-flex align-items-center justify-content-between gap-2">
        <div class="form-check mb-1">
            <input class="form-check-input" type="radio" name="primary_agent" value="{{ $i }}" id="agent-{{ $i }}-primary" @checked($primary)>
            <label class="form-check-label small" for="agent-{{ $i }}-primary">Primary</label>
        </div>
        <button type="button" class="btn btn-sm btn-outline-danger" data-agent-remove aria-label="Remove agent"><i class="bi bi-trash"></i></button>
    </div>
</div>
