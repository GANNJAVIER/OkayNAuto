/**
 * Administration module: behaviour for the Users, Roles & Permissions, Audit Trail,
 * Backup & Restore and Settings screens.
 * Loaded per view with @vite('resources/js/pages/admin.js').
 *
 *  - [data-reset-password]    fills the shared #reset-password modal from a user list row
 *  - [data-password-generate] fills a password field (and its confirmation) with a random password
 *  - [data-role-picker]       shows "what this role can do" for the selected role
 *  - [data-user-username]     suggests a username from the full name on the add-user form
 *  - [data-permission-editor] counts and highlights changed permissions on the role form
 *  - [data-enables]           a checkbox that enables/disables a group of fields
 *
 * The confirmation dialog, URL tabs and reopening a failed modal are global
 * (resources/js/components).
 */
import { Modal } from 'bootstrap';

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

document.addEventListener('DOMContentLoaded', () => {
  initResetPasswordModal();
  initPasswordGenerators();
  initRolePicker();
  initUsernameSuggestion();
  initPermissionEditor();
  initEnableToggles();
});
