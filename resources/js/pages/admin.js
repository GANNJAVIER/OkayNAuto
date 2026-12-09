/**
 * Administration module: behaviour for the Users, Roles & Permissions, Audit Trail,
 * Backup & Restore and Settings screens.
 * Loaded per view with @vite('resources/js/pages/admin.js').
 *
 *  - [data-confirm-action]    opens #admin-confirm with its own title, message, form action,
 *                             optional reason (data-confirm-reason) and typed word (data-confirm-phrase)
 *  - [data-reset-password]    fills the shared #reset-password modal from a user list row
 *  - [data-password-generate] fills a password field (and its confirmation) with a random password
 *  - [data-role-picker]       shows "what this role can do" for the selected role
 *  - [data-user-username]     suggests a username from the full name on the add-user form
 *  - [data-permission-editor] counts and highlights changed permissions on the role form
 *  - [data-enables]           a checkbox that enables/disables a group of fields
 *  - [data-hash-tabs]         remembers the open tab in the URL (#sign-ins); [data-show-tab] opens one
 *  - [data-reopen-modal]      reopens the modal whose form failed validation
 */
import { Modal, Tab } from 'bootstrap';

function initConfirmDialog() {
  const modalEl = document.getElementById('admin-confirm');
  if (!modalEl) return;

  const form = modalEl.querySelector('form');
  const field = (name) => modalEl.querySelector(`[data-confirm-field="${name}"]`);
  const button = field('button');
  const phraseInput = field('phrase').querySelector('input');
  let phrase = '';

  const updateButton = () => {
    button.disabled = phrase !== '' && phraseInput.value.trim() !== phrase;
  };

  const open = (trigger, { keepValues = false } = {}) => {
    const data = trigger.dataset;
    const variant = data.confirmVariant || 'danger';

    form.action = data.confirmAction;
    field('action-input').value = data.confirmAction;
    field('method').value = data.confirmMethod || 'POST';
    modalEl.querySelector('.modal-title').textContent = data.confirmTitle || 'Are you sure?';
    field('message').textContent = data.confirmMessage || '';
    field('icon').className = `ona-stat__icon flex-shrink-0 bg-${variant}-subtle text-${variant}`;
    button.textContent = data.confirmButton || 'Confirm';
    button.className = `btn btn-${variant}`;

    const reason = field('reason');
    const textarea = reason.querySelector('textarea');
    reason.hidden = !('confirmReason' in data);
    textarea.required = !reason.hidden;

    phrase = data.confirmPhrase || '';
    field('phrase').hidden = phrase === '';
    field('phrase').querySelector('label').textContent = `Type ${phrase} to confirm`;
    phraseInput.placeholder = phrase;

    if (!keepValues) {
      textarea.value = '';
      phraseInput.value = '';
      modalEl.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    }
    updateButton();

    Modal.getOrCreateInstance(modalEl).show();
  };

  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-confirm-action]');
    if (trigger) open(trigger);
  });
  phraseInput.addEventListener('input', updateButton);

  // After a failed submit (e.g. missing reason), reopen for the same action.
  const previous = field('action-input').value;
  if (previous && modalEl.querySelector('.is-invalid')) {
    const trigger = [...document.querySelectorAll('[data-confirm-action]')].find((el) => el.dataset.confirmAction === previous);
    if (trigger) open(trigger, { keepValues: true });
  }
}

function initResetPasswordModal() {
  const form = document.querySelector('[data-reset-form]');
  if (!form) return;

  const modalEl = form.closest('.modal');
  const field = (name) => form.querySelector(`[data-reset-field="${name}"]`);

  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-reset-password]');
    if (!trigger) return;

    const data = JSON.parse(trigger.dataset.resetPassword);
    form.action = data.action;
    field('action').value = data.action;
    field('name').textContent = data.name;
    field('name-input').value = data.name;
    field('username').textContent = data.username;
    form.querySelectorAll('input[name="password"], input[name="password_confirmation"]').forEach((input) => {
      input.value = '';
      input.type = 'password';
    });
    form.querySelectorAll('[data-password-toggle]').forEach((toggle) => { toggle.textContent = 'Show'; });
    form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

    Modal.getOrCreateInstance(modalEl).show();
  });

  modalEl.addEventListener('shown.bs.modal', () => form.querySelector('input[name="password"]').focus());
}

/** Readable random password: no 0/O or 1/l/I, so it can be read out loud. */
function randomPassword(length = 10) {
  const chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
  const values = crypto.getRandomValues(new Uint32Array(length));
  return [...values].map((value) => chars[value % chars.length]).join('');
}

function initPasswordGenerators() {
  document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-password-generate]');
    if (!button) return;

    const input = document.querySelector(button.dataset.passwordGenerate);
    const confirm = document.querySelector(button.dataset.passwordConfirm);
    const password = randomPassword();

    input.value = password;
    input.type = 'text'; // show it so it can be written down
    if (confirm) confirm.value = password;
    [input, confirm].forEach((el) => el?.classList.remove('is-invalid'));

    const toggle = document.querySelector(`[data-password-toggle="${button.dataset.passwordGenerate}"]`);
    if (toggle) {
      toggle.textContent = 'Hide';
      toggle.setAttribute('aria-label', 'Hide password');
    }
    input.select();
  });
}

function initRolePicker() {
  const picker = document.querySelector('[data-role-picker]');
  if (!picker) return;

  picker.addEventListener('change', (event) => {
    if (event.target.name !== 'role') return;
    document.querySelectorAll('[data-role-permissions]').forEach((panel) => {
      panel.hidden = panel.dataset.rolePermissions !== event.target.value;
    });
  });
}

function initUsernameSuggestion() {
  const username = document.querySelector('[data-user-username]');
  const name = document.querySelector('[data-user-name]');
  // Only on the add form, and only until the username is typed by hand.
  if (!username || !name || username.value) return;

  let touched = false;
  username.addEventListener('input', () => { touched = username.value !== ''; });

  name.addEventListener('input', () => {
    if (touched) return;
    const [first = '', ...rest] = name.value
      .normalize('NFD').replace(/[̀-ͯ]/g, '') // ñ → n
      .toLowerCase().replace(/[^a-z\s]/g, '').trim().split(/\s+/);
    const last = rest.length ? rest[rest.length - 1] : '';
    username.value = [first, last].filter(Boolean).join('.').slice(0, 30);
  });
}

function initPermissionEditor() {
  const form = document.querySelector('[data-permission-editor]');
  if (!form) return;

  const rows = [...form.querySelectorAll('[data-permission-row]')];
  const counter = form.querySelector('[data-permission-changes]');

  const refresh = () => {
    let changed = 0;
    rows.forEach((row) => {
      const checked = row.querySelector('input[type="radio"]:checked');
      const isChanged = checked && checked.value !== row.dataset.saved;
      row.classList.toggle('table-warning', Boolean(isChanged));
      if (isChanged) changed += 1;
    });
    counter.textContent = changed ? `${changed} unsaved ${changed === 1 ? 'change' : 'changes'}` : 'No changes yet';
    counter.classList.toggle('text-warning-emphasis', changed > 0);
  };

  form.addEventListener('change', refresh);
  refresh();
}

function initEnableToggles() {
  document.querySelectorAll('[data-enables]').forEach((checkbox) => {
    const target = document.querySelector(checkbox.dataset.enables);
    if (!target) return;

    const refresh = () => { target.disabled = !checkbox.checked; };
    checkbox.addEventListener('change', refresh);
    refresh();
  });
}

function initHashTabs() {
  document.querySelectorAll('[data-hash-tabs]').forEach((nav) => {
    const show = (id) => {
      const button = nav.querySelector(`[data-bs-target="#pane-${id}"]`);
      if (button) Tab.getOrCreateInstance(button).show();
      return button;
    };

    // A form that failed validation picks its own tab (server-side); otherwise follow the URL.
    if (window.location.hash && !document.querySelector('.is-invalid')) show(window.location.hash.slice(1));

    nav.addEventListener('shown.bs.tab', (event) => {
      const id = event.target.dataset.bsTarget.replace('#pane-', '');
      window.history.replaceState(null, '', `#${id}`);
    });

    document.addEventListener('click', (event) => {
      const link = event.target.closest('[data-show-tab]');
      if (!link) return;
      event.preventDefault();
      show(link.dataset.showTab)?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  });
}

function reopenFailedModal() {
  const id = document.querySelector('[data-reopen-modal]')?.dataset.reopenModal;
  if (!id || id === 'admin-confirm') return; // the confirm dialog reopens itself

  const modalEl = document.getElementById(id);
  if (modalEl && modalEl.querySelector('.is-invalid')) {
    Modal.getOrCreateInstance(modalEl).show();
  }
}

document.addEventListener('DOMContentLoaded', () => {
  initConfirmDialog();
  initResetPasswordModal();
  initPasswordGenerators();
  initRolePicker();
  initUsernameSuggestion();
  initPermissionEditor();
  initEnableToggles();
  initHashTabs();
  reopenFailedModal();
});
