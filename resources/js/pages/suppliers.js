/**
 * Suppliers module: behaviour for the supplier and accounts payable screens.
 * Loaded per view with @vite('resources/js/pages/suppliers.js').
 *
 *  - [data-confirm-action]  opens #supplier-confirm with its own title, message and form action
 *  - [data-payment]         fills the shared #record-payment modal from a payables row
 *  - [data-payment-form]    "pay full balance", balance-after preview, reference hint
 *  - [data-edit-cost]       fills the #edit-cost modal on the supplier page
 *  - [data-agent-list]      add / remove agent rows in the supplier form
 *  - [data-hash-tabs]       remembers the open tab in the URL (#invoices)
 *  - [data-reopen-modal]    reopens the modal whose form failed validation
 */
import { Modal, Tab } from 'bootstrap';
import { formatPeso } from '../utils/format';

function initConfirmDialog() {
  const modalEl = document.getElementById('supplier-confirm');
  if (!modalEl) return;

  const form = modalEl.querySelector('form');
  const field = (name) => modalEl.querySelector(`[data-confirm-field="${name}"]`);

  const open = (trigger, { keepValues = false } = {}) => {
    const data = trigger.dataset;
    const variant = data.confirmVariant || 'danger';

    form.action = data.confirmAction;
    field('action-input').value = data.confirmAction;
    field('method').value = data.confirmMethod || 'POST';
    modalEl.querySelector('.modal-title').textContent = data.confirmTitle || 'Are you sure?';
    field('message').textContent = data.confirmMessage || '';
    field('icon').className = `ona-stat__icon flex-shrink-0 bg-${variant}-subtle text-${variant}`;

    const button = field('button');
    button.textContent = data.confirmButton || 'Confirm';
    button.className = `btn btn-${variant}`;

    const reason = field('reason');
    const needsReason = 'confirmReason' in data;
    reason.hidden = !needsReason;
    reason.querySelector('textarea').required = needsReason;
    if (!keepValues) {
      reason.querySelector('textarea').value = '';
      reason.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
    }

    Modal.getOrCreateInstance(modalEl).show();
  };

  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-confirm-action]');
    if (trigger) open(trigger);
  });

  // After a failed submit (e.g. missing reason), reopen for the same action.
  const previous = field('action-input').value;
  if (previous && modalEl.querySelector('.is-invalid')) {
    const trigger = [...document.querySelectorAll('[data-confirm-action]')].find((el) => el.dataset.confirmAction === previous);
    if (trigger) open(trigger, { keepValues: true });
  }
}

function initPaymentModal() {
  const form = document.querySelector('[data-payment-form]');
  if (!form) return;

  const modalEl = form.closest('.modal');
  const field = (name) => form.querySelector(`[data-payment-field="${name}"]`);
  const amount = form.querySelector('[data-payment-amount]');
  const method = form.querySelector('[data-payment-method]');
  const reference = form.querySelector('[data-payment-reference]');

  const updatePreview = () => {
    const balance = parseFloat(form.dataset.balance);
    const value = parseFloat(amount.value);
    if (Number.isNaN(balance)) return;

    const after = balance - (Number.isNaN(value) ? 0 : value);
    field('after').textContent = formatPeso(Math.max(after, 0));
    field('warning').hidden = !(after < 0);
  };

  const updateReference = () => {
    const isCash = method.value === 'cash';
    reference.required = !isCash;
    reference.placeholder = isCash ? 'Not needed for cash' : 'Check / transfer no.';
  };

  const fill = (data, { keepValues = false } = {}) => {
    form.action = data.action;
    form.dataset.balance = data.balance;
    field('id').value = data.id;
    field('invoice').textContent = data.invoice;
    field('supplier').textContent = data.supplier;
    field('due').textContent = data.due;
    field('balance').textContent = formatPeso(data.balance);

    if (!keepValues) {
      form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
      amount.value = '';
      reference.value = '';
    }
    updatePreview();
  };

  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-payment]');
    if (!trigger) return;
    fill(JSON.parse(trigger.dataset.payment));
    Modal.getOrCreateInstance(modalEl).show();
  });

  form.querySelector('[data-payment-full]').addEventListener('click', () => {
    amount.value = parseFloat(form.dataset.balance || 0).toFixed(2);
    updatePreview();
    amount.focus();
  });

  amount.addEventListener('input', updatePreview);
  method.addEventListener('change', updateReference);
  updateReference();
  updatePreview();

  // Payables list: after a failed submit, restore the invoice the payment was for.
  const reopen = document.querySelector('[data-reopen-payable]');
  const previousId = reopen?.dataset.reopenPayable;
  if (previousId) {
    const trigger = document.querySelector(`[data-payable-id="${previousId}"]`);
    if (trigger) fill(JSON.parse(trigger.dataset.payment), { keepValues: true });
  }
}

function initEditCostModal() {
  const modalEl = document.getElementById('edit-cost');
  if (!modalEl) return;

  const form = modalEl.querySelector('form');
  const field = (name) => form.querySelector(`[data-edit-cost-field="${name}"]`);

  document.addEventListener('click', (event) => {
    const trigger = event.target.closest('[data-edit-cost]');
    if (!trigger) return;

    const data = JSON.parse(trigger.dataset.editCost);
    form.action = data.action;
    field('action').value = data.action;
    field('product').textContent = data.product;
    field('product-input').value = data.product;
    form.querySelector('input[name="new_cost"]').value = Number(data.cost).toFixed(2);
    form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));

    Modal.getOrCreateInstance(modalEl).show();
  });
}

function initAgentRows() {
  const list = document.querySelector('[data-agent-list]');
  if (!list) return;

  const template = document.querySelector('[data-agent-template]');
  const empty = document.querySelector('[data-agent-empty]');
  // Continue after the highest index already used, so names never collide.
  let next = Math.max(-1, ...[...list.querySelectorAll('input[name="primary_agent"]')].map((el) => Number(el.value))) + 1;

  const refresh = () => {
    const rows = list.querySelectorAll('[data-agent-row]');
    empty.hidden = rows.length > 0;
    // Keep one primary agent selected.
    if (rows.length && !list.querySelector('input[name="primary_agent"]:checked')) {
      rows[0].querySelector('input[name="primary_agent"]').checked = true;
    }
  };

  document.querySelector('[data-agent-add]').addEventListener('click', () => {
    const html = template.innerHTML.replaceAll('__INDEX__', String(next++));
    list.insertAdjacentHTML('beforeend', html);
    list.lastElementChild.querySelector('input').focus();
    refresh();
  });

  list.addEventListener('click', (event) => {
    const button = event.target.closest('[data-agent-remove]');
    if (!button) return;
    button.closest('[data-agent-row]').remove();
    refresh();
  });

  refresh();
}

function initHashTabs() {
  document.querySelectorAll('[data-hash-tabs]').forEach((nav) => {
    const fromHash = window.location.hash && nav.querySelector(`[data-bs-target="#pane-${window.location.hash.slice(1)}"]`);
    if (fromHash) Tab.getOrCreateInstance(fromHash).show();

    nav.addEventListener('shown.bs.tab', (event) => {
      const id = event.target.dataset.bsTarget.replace('#pane-', '');
      window.history.replaceState(null, '', `#${id}`);
    });
  });
}

function reopenFailedModal() {
  const id = document.querySelector('[data-reopen-modal]')?.dataset.reopenModal;
  if (!id || id === 'supplier-confirm') return; // the confirm dialog reopens itself

  const modalEl = document.getElementById(id);
  if (modalEl && modalEl.querySelector('.is-invalid')) {
    Modal.getOrCreateInstance(modalEl).show();
  }
}

document.addEventListener('DOMContentLoaded', () => {
  initConfirmDialog();
  initPaymentModal();
  initEditCostModal();
  initAgentRows();
  initHashTabs();
  reopenFailedModal();
});
