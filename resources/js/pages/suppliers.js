/**
 * Suppliers module: behaviour for the supplier and accounts payable screens.
 * Loaded per view with @vite('resources/js/pages/suppliers.js').
 *
 *  - [data-payment]         fills the shared #record-payment modal from a payables row
 *  - [data-payment-form]    "pay full balance", balance-after preview, reference hint
 *  - [data-edit-cost]       fills the #edit-cost modal on the supplier page
 *  - [data-agent-list]      add / remove agent rows in the supplier form
 *
 * The confirmation dialog, URL tabs and reopening a failed modal are global
 * (resources/js/components).
 */
import { Modal } from 'bootstrap';
import { formatPeso } from '../utils/format';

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

document.addEventListener('DOMContentLoaded', () => {
  initPaymentModal();
  initEditCostModal();
  initAgentRows();
});
