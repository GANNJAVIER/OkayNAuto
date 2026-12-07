/**
 * Point-of-sale cart (sales/create).
 *
 * Frontend only: builds the cart in the browser, checks requested quantity
 * against displayed stock and marks shortfalls as pending items. Submission
 * posts the cart as hidden inputs to sales.store.
 */
import { formatPeso } from '../utils/format';

const cart = new Map();

const els = {
  search: document.querySelector('[data-pos-search]'),
  products: document.querySelectorAll('[data-pos-product]'),
  body: document.querySelector('[data-pos-cart]'),
  empty: document.querySelector('[data-pos-empty]'),
  subtotal: document.querySelector('[data-pos-subtotal]'),
  discount: document.querySelector('[data-pos-discount]'),
  total: document.querySelector('[data-pos-total]'),
  inputs: document.querySelector('[data-pos-inputs]'),
  customer: document.querySelector('[data-pos-customer]'),
  paymentType: document.querySelectorAll('[name="payment_type"]'),
};

function render() {
  els.body.innerHTML = '';
  els.inputs.innerHTML = '';
  let subtotal = 0;
  let index = 0;

  cart.forEach((item, id) => {
    const lineTotal = item.qty * item.price;
    const pending = Math.max(item.qty - item.stock, 0);
    subtotal += lineTotal;

    const row = document.createElement('tr');
    row.innerHTML = `
      <td>
        <div class="fw-semibold">${item.name}</div>
        ${pending ? `<span class="badge text-bg-warning">${pending} pending (stock ${item.stock})</span>` : ''}
      </td>
      <td style="width: 110px">
        <input type="number" min="1" class="form-control form-control-sm" value="${item.qty}" data-qty="${id}">
      </td>
      <td class="ona-num">${formatPeso(item.price)}</td>
      <td class="ona-num">${formatPeso(lineTotal)}</td>
      <td class="text-end">
        <button type="button" class="btn btn-sm btn-link text-danger" data-remove="${id}" aria-label="Remove">
          <i class="bi bi-x-lg"></i>
        </button>
      </td>`;
    els.body.appendChild(row);

    els.inputs.insertAdjacentHTML(
      'beforeend',
      `<input type="hidden" name="items[${index}][product_id]" value="${id}">
       <input type="hidden" name="items[${index}][quantity]" value="${item.qty}">`,
    );
    index += 1;
  });

  const discount = Number(els.discount.value) || 0;
  els.empty.classList.toggle('d-none', cart.size > 0);
  els.subtotal.textContent = formatPeso(subtotal);
  els.total.textContent = formatPeso(Math.max(subtotal - discount, 0));
}

els.products.forEach((el) => {
  el.addEventListener('click', () => {
    const { id, name, price, stock } = el.dataset;
    const existing = cart.get(id);
    if (existing) {
      existing.qty += 1;
    } else {
      cart.set(id, { name, price: Number(price), stock: Number(stock), qty: 1 });
    }
    render();
  });
});

els.body.addEventListener('input', (event) => {
  const id = event.target.dataset.qty;
  if (!id) return;
  cart.get(id).qty = Math.max(Number(event.target.value) || 1, 1);
  render();
});

els.body.addEventListener('click', (event) => {
  const button = event.target.closest('[data-remove]');
  if (!button) return;
  cart.delete(button.dataset.remove);
  render();
});

els.discount.addEventListener('input', render);

els.search.addEventListener('input', () => {
  const term = els.search.value.trim().toLowerCase();
  els.products.forEach((el) => {
    el.classList.toggle('d-none', !el.dataset.search.includes(term));
  });
});

// Credit sales require a trusted customer.
els.paymentType.forEach((radio) =>
  radio.addEventListener('change', () => {
    els.customer.required = radio.value === 'credit' && radio.checked;
  }),
);

render();
