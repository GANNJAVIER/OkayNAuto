/**
 * Receive payment: shows how the amount is applied to the customer's unpaid
 * receipts, oldest first, and what is left over as an advance.
 * Mirrors App\Services\Billing\Ledger::allocate(): the server applies the
 * payment again on save, so this is only a preview.
 */
import { formatPeso } from '../utils/format';

const toCentavos = (value) => Math.round((parseFloat(value) || 0) * 100);

function initAllocationPreview(form) {
  const amount = form.querySelector('[data-payment-amount]');
  const advance = form.querySelector('[data-payment-advance]');
  const rows = [...form.querySelectorAll('[data-receipt]')];

  const update = () => {
    let left = Math.max(toCentavos(amount.value), 0);

    rows.forEach((row) => {
      const balance = toCentavos(row.dataset.balance);
      const applied = Math.min(left, balance);
      left -= applied;

      row.querySelector('[data-applies]').textContent = applied > 0 ? formatPeso(applied / 100) : '—';
      row.querySelector('[data-left]').textContent = formatPeso((balance - applied) / 100);
    });

    advance.textContent = formatPeso(left / 100);
  };

  amount.addEventListener('input', update);
  update();
}

document.addEventListener('DOMContentLoaded', () => {
  // Reload the page for the chosen customer.
  document.querySelectorAll('[data-auto-submit]').forEach((select) => {
    select.addEventListener('change', () => select.form.submit());
  });

  document.querySelectorAll('[data-payment-form]').forEach(initAllocationPreview);
});
