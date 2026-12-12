/**
 * Sales: the New sale (point of sale) screen.
 * Loaded by resources/views/sales/create.blade.php.
 *
 *  - [data-pos-search]    filters the product list; Enter adds the first match (or an exact SKU / barcode)
 *  - [data-pos-add]       adds a product to the cart (or one more of it)
 *  - [data-pos-cart]      cart rows with quantity and remove; builds items[i][product_id|quantity]
 *  - pending items        a quantity above stock on hand is shown as "N now, M pending"
 *  - [data-pos-type]      cash shows amount received and change; credit needs a trusted customer
 *  - [data-pos-customer]  shows credit limit, available credit and credit hold, and blocks credit when needed
 *
 * The server checks everything again (SaleController::store): this only helps the cashier.
 */
import { askConfirm } from '../components/confirm-dialog';
import { formatPeso } from '../utils/format';

const round2 = (value) => Math.round(value * 100) / 100;

function initPos(form) {
  const products = new Map(JSON.parse(form.dataset.posProducts).map((p) => [p.id, p]));
  const customers = new Map(JSON.parse(form.dataset.posCustomers).map((c) => [c.id, c]));
  const cart = new Map(); // product id => quantity

  const $ = (selector) => form.querySelector(selector);
  const cartBody = $('[data-pos-cart]');
  const emptyBody = $('[data-pos-empty]');
  const template = $('[data-pos-row-template]');
  const search = $('[data-pos-search]');
  const customerSelect = $('[data-pos-customer]');
  const customerInfo = $('[data-pos-customer-info]');
  const discountInput = $('[data-pos-discount]');
  const discountReason = $('[data-pos-discount-reason]');
  const tendered = $('[data-pos-tendered]');
  const cashBox = $('[data-pos-cash-box]');
  const pendingNote = $('[data-pos-pending-note]');
  const block = $('[data-pos-block]');
  const submit = $('[data-pos-submit]');
  const total = (name) => $(`[data-pos-total="${name}"]`);

  const paymentType = () => form.querySelector('[data-pos-type]:checked')?.value || 'cash';
  const customer = () => customers.get(Number(customerSelect.value)) || null;

  const totals = () => {
    const subtotal = round2([...cart].reduce((sum, [id, qty]) => sum + products.get(id).price * qty, 0));
    const discount = Math.min(Math.max(parseFloat(discountInput.value) || 0, 0), subtotal);
    return { subtotal, discount, total: round2(subtotal - discount) };
  };

  // ---- Product search -------------------------------------------------------
  const productRows = [...form.querySelectorAll('[data-pos-product]')];

  const filterProducts = () => {
    const term = search.value.trim().toLowerCase();
    let shown = 0;
    productRows.forEach((row) => {
      const match = !term || row.dataset.posSearchText.includes(term);
      row.hidden = !match;
      if (match) shown += 1;
    });
    $('[data-pos-no-match]').hidden = shown > 0;
  };

  search.addEventListener('input', filterProducts);
  search.addEventListener('keydown', (event) => {
    if (event.key !== 'Enter') return;
    event.preventDefault(); // never submit the sale from the search box
    const term = search.value.trim().toLowerCase();
    if (!term) return;
    const exact = [...products.values()].find((p) => p.sku.toLowerCase() === term);
    const first = exact ? null : productRows.find((row) => !row.hidden);
    const id = exact ? exact.id : first && Number(first.dataset.posProduct);
    if (id) {
      add(id);
      search.value = '';
      filterProducts();
    }
  });

  // ---- Cart -----------------------------------------------------------------
  const add = (id, qty = 1) => {
    if (!products.has(id)) return;
    cart.set(id, Math.min((cart.get(id) || 0) + qty, 999));
    render();
    cartBody.querySelector(`[data-pos-row][data-id="${id}"] [data-pos-field="quantity"]`)?.focus();
  };

  const render = () => {
    cartBody.replaceChildren();
    let index = 0;

    cart.forEach((qty, id) => {
      const product = products.get(id);
      const row = template.content.firstElementChild.cloneNode(true);
      const field = (name) => row.querySelector(`[data-pos-field="${name}"]`);

      row.dataset.id = id;
      field('product_id').name = `items[${index}][product_id]`;
      field('product_id').value = id;
      field('quantity').name = `items[${index}][quantity]`;
      field('quantity').value = qty;
      field('name').textContent = product.name;
      field('sku').textContent = `${product.sku} · per ${product.unit}`;
      field('price').textContent = formatPeso(product.price);
      field('amount').textContent = formatPeso(product.price * qty);

      const now = Math.max(Math.min(qty, product.stock), 0);
      const pending = qty - now;
      field('pending').hidden = pending === 0;
      field('pending').innerHTML = `<i class="bi bi-hourglass-split"></i> ${now} now, ${pending} pending (${product.stock} on hand)`;

      cartBody.append(row);
      index += 1;
    });

    emptyBody.hidden = cart.size > 0;
    update();
  };

  cartBody.addEventListener('change', (event) => {
    const input = event.target.closest('[data-pos-field="quantity"]');
    if (!input) return;
    const id = Number(input.closest('[data-pos-row]').dataset.id);
    const qty = Math.min(Math.max(parseInt(input.value, 10) || 0, 0), 999);
    if (qty === 0) cart.delete(id);
    else cart.set(id, qty);
    render();
  });

  cartBody.addEventListener('click', (event) => {
    const button = event.target.closest('[data-pos-remove]');
    if (!button) return;
    cart.delete(Number(button.closest('[data-pos-row]').dataset.id));
    render();
  });

  form.addEventListener('click', (event) => {
    const button = event.target.closest('[data-pos-add]');
    if (button) add(Number(button.dataset.posAdd));
  });

  $('[data-pos-clear]').addEventListener('click', async () => {
    if (cart.size && !(await askConfirm({ title: 'Clear the cart?', message: 'Every item and the discount are removed so you can start over.', button: 'Clear cart', variant: 'danger' }))) return;
    cart.clear();
    discountInput.value = '';
    discountReason.value = '';
    tendered.value = '';
    render();
    search.focus();
  });

  // ---- Customer and credit --------------------------------------------------
  const showCustomer = () => {
    const c = customer();
    if (!c) {
      customerInfo.innerHTML = paymentType() === 'credit'
        ? '<div class="alert alert-info small py-2 mb-0">Choose the trusted customer to charge this sale to.</div>'
        : '';
      return;
    }

    const rows = [
      ['Credit limit', formatPeso(c.limit)],
      ['Balance owed', formatPeso(c.balance)],
      ['Available credit', formatPeso(c.available)],
    ];
    if (c.advance > 0) rows.push(['Advance (paid ahead)', formatPeso(c.advance)]);

    customerInfo.innerHTML = `
      <div class="rounded border bg-light p-2 small">
        ${rows.map(([label, value]) => `<div class="d-flex justify-content-between"><span class="text-secondary">${label}</span><span class="ona-tabular">${value}</span></div>`).join('')}
        ${c.hold ? `<div class="text-danger mt-2"><i class="bi bi-slash-circle"></i> On credit hold: ${formatPeso(c.overdue)} overdue.
          <a href="${encodeURI(c.url)}" target="_blank" rel="noopener">Customer page</a></div>` : ''}
      </div>`;
  };

  // ---- Totals, change and what blocks the sale ------------------------------
  const update = () => {
    const { subtotal, discount, total: due } = totals();
    const isCash = paymentType() === 'cash';
    const c = customer();

    total('subtotal').textContent = formatPeso(subtotal);
    total('discount').textContent = discount ? `− ${formatPeso(discount)}` : formatPeso(0);
    total('total').textContent = formatPeso(due);

    discountReason.required = discount > 0;

    cashBox.hidden = !isCash;
    tendered.required = isCash;
    const received = parseFloat(tendered.value);
    const change = Number.isNaN(received) ? 0 : round2(received - due);
    total('change').textContent = formatPeso(Math.max(change, 0));
    total('change').classList.toggle('text-danger', change < 0);
    total('change').classList.toggle('text-success', change >= 0);

    const pending = [...cart].reduce((sum, [id, qty]) => sum + Math.max(qty - Math.max(products.get(id).stock, 0), 0), 0);
    pendingNote.hidden = pending === 0;
    pendingNote.querySelector('span').textContent = `${pending} ${pending === 1 ? 'item is' : 'items are'} not in stock. The customer pays for everything now and picks up the rest when stock arrives.`;

    let problem = '';
    if (!isCash) {
      if (!c) problem = 'A credit sale needs a trusted customer.';
      else if (c.hold) problem = `${c.name} is on credit hold. Take cash, or ask the owner to allow one credit sale.`;
      else if (due > c.available) problem = `This sale is more than ${c.name}'s available credit of ${formatPeso(c.available)}.`;
    } else if (!Number.isNaN(received) && cart.size && received < due) {
      problem = `The amount received is ${formatPeso(due - received)} short.`;
    }
    if (discount > 0 && discount >= subtotal) problem = 'The discount must be less than the subtotal.';

    block.hidden = !problem;
    block.textContent = problem;
    submit.disabled = cart.size === 0 || Boolean(problem);

    showCustomer();
  };

  form.querySelectorAll('[data-pos-type]').forEach((radio) => radio.addEventListener('change', update));
  customerSelect.addEventListener('change', update);
  discountInput.addEventListener('input', update);
  tendered.addEventListener('input', update);

  form.querySelector('[data-pos-quick-cash]').addEventListener('click', (event) => {
    const button = event.target.closest('[data-pos-cash]');
    if (!button) return;
    const { total: due } = totals();
    const value = button.dataset.posCash === 'exact' ? due : (parseFloat(tendered.value) || 0) + Number(button.dataset.posCash);
    tendered.value = value.toFixed(2);
    update();
  });

  form.addEventListener('submit', (event) => {
    if (cart.size === 0) {
      event.preventDefault();
      search.focus();
    }
  });

  // Restore the cart after a failed submit.
  JSON.parse(form.dataset.posInitial).forEach(({ id, qty }) => {
    if (products.has(id) && qty > 0) cart.set(id, qty);
  });
  render();
}

document.addEventListener('DOMContentLoaded', () => {
  const form = document.querySelector('[data-pos]');
  if (form) initPos(form);
});
