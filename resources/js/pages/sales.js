/**
 * Sales: the return form.
 * Loaded by sales/returns/create.blade.php.
 *
 *  - [data-return-form]   live refund per line and total, back-to-stock / set-aside / exchanged counts,
 *                         and a warning when an exchange asks for more than is in stock
 */
import { formatPeso } from '../utils/format';

function initReturnForm(form) {
  const lines = [...form.querySelectorAll('[data-return-line]')];
  const summary = (name) => form.querySelector(`[data-return-summary="${name}"]`);

  const update = () => {
    let total = 0;
    let restock = 0;
    let aside = 0;
    let exchange = 0;
    let picked = 0;

    lines.forEach((line) => {
      const qtyInput = line.querySelector('[data-return-qty]');
      const qty = Math.max(parseInt(qtyInput.value, 10) || 0, 0);
      const resolution = line.querySelector('[data-return-resolution]').value;
      const condition = line.querySelector('select[name$="[condition]"]').value;
      const isRefund = resolution === 'refund';
      const amount = isRefund ? qty * Number(line.dataset.price) : 0;

      line.querySelector('[data-return-amount]').textContent = qty && !isRefund ? 'Exchange' : formatPeso(amount);

      const tooFew = !isRefund && qty > Number(line.dataset.stock);
      qtyInput.setCustomValidity(tooFew ? `Only ${line.dataset.stock} in stock to exchange. Refund the rest.` : '');
      qtyInput.classList.toggle('is-invalid', tooFew);

      total += amount;
      picked += qty;
      if (condition === 'sellable') restock += qty;
      else aside += qty;
      if (!isRefund) exchange += qty;
    });

    form.querySelector('[data-return-total]').textContent = formatPeso(total);
    summary('restock').textContent = restock;
    summary('aside').textContent = aside;
    summary('exchange').textContent = exchange;
    form.querySelector('[data-return-submit]').disabled = picked === 0;
  };

  form.addEventListener('input', update);
  form.addEventListener('change', update);
  update();
}

document.addEventListener('DOMContentLoaded', () => {
  const returnForm = document.querySelector('[data-return-form]');
  if (returnForm) initReturnForm(returnForm);
});
