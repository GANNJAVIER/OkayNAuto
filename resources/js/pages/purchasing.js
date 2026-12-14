/**
 * Purchasing pages.
 *  - [data-po-form]       new purchase order: add/remove product lines, live totals
 *  - [data-receive-form]  receive a delivery: accepted/rejected per line, goods value,
 *                         difference from the supplier's invoice, cost-change notes
 * The server validates everything again; this only helps while typing.
 */
import { escapeHtml, formatPeso } from '../utils/format';

const num = (input) => Number(input?.value) || 0;

function initPurchaseOrderForm(form) {
  const body = form.querySelector('[data-po-lines]');
  const template = form.querySelector('template[data-po-row]');
  const picker = form.querySelector('[data-po-product]');
  const empty = form.querySelector('[data-po-empty]');
  const supplier = form.querySelector('[name="supplier_id"]');
  const supplierCosts = JSON.parse(form.dataset.poSupplierCosts || '{}');
  let nextIndex = body.querySelectorAll('[data-po-line]').length;

  // The chosen supplier's last cost or quote, else the product's current cost.
  const costFor = (id) => supplierCosts[supplier?.value]?.[id] ?? picker.querySelector(`option[value="${id}"]`)?.dataset.cost;
  // Only the products the chosen supplier sells can be added.
  const sells = (id) => Boolean(supplier?.value) && id in (supplierCosts[supplier.value] || {});
  const pickerNote = form.querySelector('[data-po-picker-note]');
  const placeholder = picker.querySelector('[data-po-placeholder]');

  const applySupplier = () => {
    let count = 0;
    picker.querySelectorAll('option[value]:not([value=""])').forEach((option) => {
      const ok = sells(option.value);
      option.hidden = !ok;
      option.disabled = !ok;
      if (ok) count += 1;
    });
    if (picker.selectedOptions[0]?.disabled) picker.value = '';
    picker.disabled = !supplier?.value;
    placeholder.textContent = supplier?.value ? (count ? 'Choose a product…' : 'This supplier has no products yet') : 'Choose the supplier first';
    pickerNote.hidden = Boolean(supplier?.value) && count > 0;
    pickerNote.textContent = supplier?.value
      ? 'Add the products this supplier sells on its page (Suppliers > Supplier list).'
      : 'Choose the supplier first: the list shows only the products it sells.';
    form.querySelectorAll('[data-po-add]').forEach((button) => { button.hidden = !sells(button.dataset.poAdd); });
    body.querySelectorAll('[data-po-line]').forEach((row) => {
      const notSold = Boolean(supplier?.value) && !sells(row.dataset.productId);
      row.querySelector('[data-po-not-sold]').hidden = !notSold;
      row.classList.toggle('table-danger', notSold);
    });
  };

  const recalc = () => {
    let qty = 0;
    let total = 0;
    body.querySelectorAll('[data-po-line]').forEach((row) => {
      const q = num(row.querySelector('[data-po-qty]'));
      const amount = q * num(row.querySelector('[data-po-cost]'));
      row.querySelector('[data-po-line-total]').textContent = formatPeso(amount);
      qty += q;
      total += amount;
    });
    form.querySelector('[data-po-qty-total]').textContent = qty;
    form.querySelector('[data-po-total]').textContent = formatPeso(total);
    empty.hidden = body.querySelector('[data-po-line]') !== null;
  };

  const addProduct = (id) => {
    const existing = body.querySelector(`[data-po-line][data-product-id="${id}"]`);
    if (existing) {
      const qty = existing.querySelector('[data-po-qty]');
      qty.value = num(qty) + 1;
      qty.focus();
      recalc();
      return;
    }
    const option = picker.querySelector(`option[value="${id}"]`);
    if (!option || !sells(id)) return;

    const html = template.innerHTML
      .replaceAll('__I__', nextIndex++)
      .replaceAll('__ID__', escapeHtml(id))
      .replaceAll('__NAME__', escapeHtml(option.dataset.name))
      .replaceAll('__SKU__', escapeHtml(option.dataset.sku))
      .replaceAll('__UNIT__', escapeHtml(option.dataset.unit))
      .replaceAll('__STOCK__', escapeHtml(option.dataset.stock))
      .replaceAll('__COST__', escapeHtml(costFor(id)));
    body.insertAdjacentHTML('beforeend', html);
    body.lastElementChild.querySelector('[data-po-qty]').focus();
    recalc();
  };

  form.querySelector('[data-po-add-selected]')?.addEventListener('click', () => {
    if (picker.value) addProduct(picker.value);
    picker.value = '';
  });
  form.querySelectorAll('[data-po-add]').forEach((button) => {
    button.addEventListener('click', () => addProduct(button.dataset.poAdd));
  });
  body.addEventListener('click', (event) => {
    const remove = event.target.closest('[data-po-remove]');
    if (remove) {
      remove.closest('[data-po-line]').remove();
      recalc();
    }
  });
  body.addEventListener('input', (event) => {
    if (event.target.matches('[data-po-cost]')) event.target.dataset.edited = '1';
    recalc();
  });
  // A new supplier: costs nobody typed follow that supplier.
  supplier?.addEventListener('change', () => {
    body.querySelectorAll('[data-po-line]').forEach((row) => {
      const cost = row.querySelector('[data-po-cost]');
      if (!cost.dataset.edited) cost.value = costFor(row.dataset.productId);
    });
    applySupplier();
    recalc();
  });
  applySupplier();
  recalc();
}

function initReceiveForm(form) {
  const rows = [...form.querySelectorAll('[data-receive-line]')];
  const invoice = form.querySelector('[data-receive-invoice]');
  const difference = form.querySelector('[data-receive-difference]');

  const recalc = () => {
    let accepted = 0;
    let rejected = 0;
    let goods = 0;

    rows.forEach((row) => {
      const ok = num(row.querySelector('[data-receive-accepted]'));
      const bad = num(row.querySelector('[data-receive-rejected]'));
      const costInput = row.querySelector('[data-receive-cost]');
      const reason = row.querySelector('[data-receive-reason]');
      const over = ok + bad > Number(row.dataset.outstanding);

      row.querySelector('[data-receive-accepted]').classList.toggle('is-invalid', over);
      reason.required = bad > 0;
      reason.classList.toggle('is-invalid', bad > 0 && !reason.value);
      row.querySelector('[data-receive-cost-note]').hidden = Math.abs(num(costInput) - Number(row.dataset.orderedCost)) < 0.001;
      row.querySelector('[data-receive-line-total]').textContent = formatPeso(ok * num(costInput));

      accepted += ok;
      rejected += bad;
      goods += ok * num(costInput);
    });

    form.querySelector('[data-receive-accepted-total]').textContent = accepted;
    form.querySelector('[data-receive-rejected-total]').textContent = rejected;
    form.querySelector('[data-receive-goods]').textContent = formatPeso(goods);

    if (invoice.value === '') {
      difference.textContent = `Accepted goods: ${formatPeso(goods)}`;
      difference.className = 'small mb-3 text-secondary';
      return;
    }
    const diff = num(invoice) - goods;
    if (Math.abs(diff) < 0.01) {
      difference.textContent = 'Matches the accepted goods.';
      difference.className = 'small mb-3 text-success';
    } else {
      difference.textContent = `${diff > 0 ? 'More' : 'Less'} than the accepted goods by ${formatPeso(Math.abs(diff))}: give the reason below.`;
      difference.className = 'small mb-3 text-warning-emphasis';
    }
  };

  form.addEventListener('input', recalc);
  form.addEventListener('change', recalc);
  recalc();
}

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-po-form]').forEach(initPurchaseOrderForm);
  document.querySelectorAll('[data-receive-form]').forEach(initReceiveForm);
});
