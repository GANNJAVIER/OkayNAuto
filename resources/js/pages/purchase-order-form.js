/**
 * Purchase order line items (purchasing/purchase-orders/create).
 * Adds/removes rows from a <template> and keeps the order total in sync.
 */
import { formatPeso } from '../utils/format';

const table = document.querySelector('[data-po-lines]');
const template = document.querySelector('#po-line-template');
const totalEl = document.querySelector('[data-po-total]');
let index = table.querySelectorAll('tr').length;

function recalc() {
  let total = 0;
  table.querySelectorAll('tr').forEach((row) => {
    const qty = Number(row.querySelector('[data-po-qty]').value) || 0;
    const cost = Number(row.querySelector('[data-po-cost]').value) || 0;
    row.querySelector('[data-po-line-total]').textContent = formatPeso(qty * cost);
    total += qty * cost;
  });
  totalEl.textContent = formatPeso(total);
}

function addLine() {
  const html = template.innerHTML.replaceAll('__INDEX__', index++);
  table.insertAdjacentHTML('beforeend', html);
  recalc();
}

document.querySelector('[data-po-add]').addEventListener('click', addLine);

table.addEventListener('input', recalc);
table.addEventListener('change', (event) => {
  // Prefill unit cost from the selected product's last supplier cost.
  if (event.target.matches('[data-po-product]')) {
    const cost = event.target.selectedOptions[0]?.dataset.cost;
    if (cost) event.target.closest('tr').querySelector('[data-po-cost]').value = cost;
    recalc();
  }
});
table.addEventListener('click', (event) => {
  if (event.target.closest('[data-po-remove]') && table.querySelectorAll('tr').length > 1) {
    event.target.closest('tr').remove();
    recalc();
  }
});

if (!table.querySelector('tr')) addLine();
