/**
 * Product form (add and edit): shows the selling price (cost + markup) and
 * the profit per unit as the cost or markup changes, and runs the unit
 * conversion rows.
 * Mirrors App\Services\Inventory\ProductService::priceFor(): the server
 * works the price out again on save, so this is only a preview.
 */
import { formatPeso } from '../utils/format';

// Keep equal to ProductService::PRICE_ROUNDING.
const PRICE_ROUNDING = 5;

function initPricePreview(container) {
  const cost = container.querySelector('[data-price-cost]');
  const markup = container.querySelector('[data-price-markup]');
  const price = container.querySelector('[data-price-output]');
  const profit = container.querySelector('[data-profit-output]');

  const update = () => {
    const costValue = parseFloat(cost.value);
    const markupValue = parseInt(markup.value, 10);

    if (Number.isNaN(costValue) || Number.isNaN(markupValue)) {
      price.textContent = '—';
      profit.textContent = '—';
      return;
    }

    // Same steps as priceFor(): to centavos, then to the nearest ₱5 (halves go up).
    const exact = Math.round(costValue * (100 + markupValue)) / 100;
    const priceValue = Math.round(exact / PRICE_ROUNDING) * PRICE_ROUNDING;
    price.textContent = formatPeso(priceValue);
    profit.textContent = formatPeso(priceValue - costValue);
  };

  cost.addEventListener('input', update);
  markup.addEventListener('change', update);
}

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-price-form]').forEach(initPricePreview);
});

/**
 * Unit conversions: up to three rows ("1 box = 12 bottle"). Rows past the
 * first stay hidden until "Add another"; removing a row clears it (the
 * server ignores blank rows). The unit shown on each row follows the
 * product's Unit field.
 */
function initConversions(card) {
  const rows = [...card.querySelectorAll('[data-conversion-row]')];
  const add = card.querySelector('[data-conversion-add]');
  const refresh = () => {
    add.hidden = rows.every((row) => !row.hidden);
  };

  add.addEventListener('click', () => {
    const next = rows.find((row) => row.hidden);
    if (next) {
      next.hidden = false;
      next.querySelector('input').focus();
    }
    refresh();
  });

  rows.forEach((row) => {
    row.querySelector('[data-conversion-remove]').addEventListener('click', () => {
      row.querySelectorAll('input').forEach((input) => {
        input.value = '';
        input.classList.remove('is-invalid');
      });
      // Keep one row on screen so there is always somewhere to type.
      if (rows.filter((r) => !r.hidden).length > 1) {
        row.hidden = true;
      }
      refresh();
    });
  });

  refresh();
}

function initUnitLabels(form) {
  const unit = form.querySelector('[data-unit-base]');
  if (!unit) return;
  const update = () => {
    const value = unit.value.trim() || 'unit';
    form.querySelectorAll('[data-unit-label]').forEach((label) => {
      label.textContent = value;
    });
  };
  unit.addEventListener('input', update);
}

document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('[data-conversions]').forEach(initConversions);
  document.querySelectorAll('form').forEach(initUnitLabels);
});
